import { createHash, timingSafeEqual } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { createServer } from 'node:http';
import { InferenceSession, Tensor } from 'onnxruntime-node';
import sharp from 'sharp';
import { faceModels, readModel, tokenPath } from './face-models.mjs';

const frameSize = 640;
const maxBodySize = 6 * 1024 * 1024;
const templatePrefix = 'sface-2021dec:';
const landmarks = [
    [38.2946, 51.6963],
    [73.5318, 51.5014],
    [56.0252, 71.7366],
    [41.5493, 92.3655],
    [70.7299, 92.2041],
];

const [detector, recognizer, liveness] = await Promise.all(
    Object.values(faceModels).map(async (model) =>
        InferenceSession.create(await readModel(model), {
            executionProviders: ['cpu'],
            intraOpNumThreads: 2,
            interOpNumThreads: 1,
            logSeverityLevel: 3,
        }),
    ),
);

function pixelsToTensor(pixels, width, height, size, bgr) {
    const channelSize = size * size;
    const data = new Float32Array(3 * channelSize);

    for (let row = 0; row < height; row++) {
        for (let col = 0; col < width; col++) {
            const input = (row * width + col) * 3;
            const output = row * size + col;
            data[output] = pixels[input + (bgr ? 2 : 0)];
            data[output + channelSize] = pixels[input + 1];
            data[output + 2 * channelSize] = pixels[input + (bgr ? 0 : 2)];
        }
    }

    return new Tensor('float32', data, [1, 3, size, size]);
}

async function decodeImage(data) {
    try {
        return await sharp(data, { limitInputPixels: 4096 * 4096 })
            .autoOrient()
            .resize(frameSize, frameSize, { fit: 'inside' })
            .toColourspace('srgb')
            .removeAlpha()
            .raw()
            .toBuffer({ resolveWithObject: true });
    } catch {
        return null;
    }
}

function overlap(a, b) {
    const width = Math.max(
        0,
        Math.min(a.x + a.width, b.x + b.width) - Math.max(a.x, b.x),
    );
    const height = Math.max(
        0,
        Math.min(a.y + a.height, b.y + b.height) - Math.max(a.y, b.y),
    );
    const intersection = width * height;

    return (
        intersection / (a.width * a.height + b.width * b.height - intersection)
    );
}

async function findFace(image) {
    const { width, height } = image.info;
    const result = await detector.run({
        [detector.inputNames[0]]: pixelsToTensor(
            image.data,
            width,
            height,
            frameSize,
            true,
        ),
    });
    const candidates = [];

    for (const stride of [8, 16, 32]) {
        const columns = frameSize / stride;
        const classes = result['cls_' + stride].data;
        const objects = result['obj_' + stride].data;
        const boxes = result['bbox_' + stride].data;
        const points = result['kps_' + stride].data;

        for (let index = 0; index < classes.length; index++) {
            const score = Math.sqrt(
                Math.max(0, Math.min(1, classes[index])) *
                    Math.max(0, Math.min(1, objects[index])),
            );
            if (score < 0.75) continue;

            const column = index % columns;
            const row = Math.floor(index / columns);
            const centerX = (column + boxes[index * 4]) * stride;
            const centerY = (row + boxes[index * 4 + 1]) * stride;
            if (
                centerX < 0 ||
                centerX >= width ||
                centerY < 0 ||
                centerY >= height
            )
                continue;

            const boxWidth = Math.exp(boxes[index * 4 + 2]) * stride;
            const boxHeight = Math.exp(boxes[index * 4 + 3]) * stride;
            candidates.push({
                score,
                x: centerX - boxWidth / 2,
                y: centerY - boxHeight / 2,
                width: boxWidth,
                height: boxHeight,
                points: landmarks.map((_, point) => [
                    (column + points[index * 10 + point * 2]) * stride,
                    (row + points[index * 10 + point * 2 + 1]) * stride,
                ]),
            });
        }
    }

    candidates.sort((a, b) => b.score - a.score);
    const face = candidates[0];
    if (!face || face.score < 0.85 || face.width < 55 || face.height < 55)
        return null;
    if (candidates.slice(1).some((candidate) => overlap(face, candidate) < 0.3))
        return null;

    return face;
}

function alignFace(image, face) {
    const average = (points, axis) =>
        points.reduce((sum, point) => sum + point[axis], 0) / points.length;
    const [sourceX, sourceY] = [
        average(face.points, 0),
        average(face.points, 1),
    ];
    const [targetX, targetY] = [average(landmarks, 0), average(landmarks, 1)];
    let scaleCosine = 0;
    let scaleSine = 0;
    let targetVariance = 0;

    // Fit the inverse similarity transform so every output pixel can sample the source image.
    for (let point = 0; point < landmarks.length; point++) {
        const dx = landmarks[point][0] - targetX;
        const dy = landmarks[point][1] - targetY;
        const sx = face.points[point][0] - sourceX;
        const sy = face.points[point][1] - sourceY;
        scaleCosine += dx * sx + dy * sy;
        scaleSine += dx * sy - dy * sx;
        targetVariance += dx * dx + dy * dy;
    }
    scaleCosine /= targetVariance;
    scaleSine /= targetVariance;

    const size = 112;
    const pixels = Buffer.alloc(size * size * 3);
    const { width, height } = image.info;
    for (let row = 0; row < size; row++) {
        for (let col = 0; col < size; col++) {
            const x =
                sourceX +
                scaleCosine * (col - targetX) -
                scaleSine * (row - targetY);
            const y =
                sourceY +
                scaleSine * (col - targetX) +
                scaleCosine * (row - targetY);
            const left = Math.floor(x);
            const top = Math.floor(y);
            if (left < 0 || top < 0 || left + 1 >= width || top + 1 >= height)
                continue;

            const horizontal = x - left;
            const vertical = y - top;
            for (let channel = 0; channel < 3; channel++) {
                const first = (top * width + left) * 3 + channel;
                const second = first + width * 3;
                const upper =
                    image.data[first] * (1 - horizontal) +
                    image.data[first + 3] * horizontal;
                const lower =
                    image.data[second] * (1 - horizontal) +
                    image.data[second + 3] * horizontal;
                pixels[(row * size + col) * 3 + channel] = Math.round(
                    upper * (1 - vertical) + lower * vertical,
                );
            }
        }
    }

    return pixelsToTensor(pixels, size, size, size, false);
}

async function embedding(image, face) {
    const result = await recognizer.run({
        [recognizer.inputNames[0]]: alignFace(image, face),
    });
    const values = result[recognizer.outputNames[0]].data;
    const norm = Math.hypot(...values);

    return norm > 0 && Number.isFinite(norm)
        ? Float32Array.from(values, (value) => value / norm)
        : null;
}

async function isLive(image, face) {
    const size = 80;
    const { width, height } = image.info;
    const scale = Math.min(
        (width - 1) / face.width,
        (height - 1) / face.height,
        2.7,
    );
    const cropWidth = Math.floor(face.width * scale);
    const cropHeight = Math.floor(face.height * scale);
    const left = Math.max(
        0,
        Math.min(
            width - cropWidth,
            Math.floor(face.x + (face.width - cropWidth) / 2),
        ),
    );
    const top = Math.max(
        0,
        Math.min(
            height - cropHeight,
            Math.floor(face.y + (face.height - cropHeight) / 2),
        ),
    );
    const pixels = await sharp(image.data, {
        raw: { width, height, channels: 3 },
    })
        .extract({ left, top, width: cropWidth, height: cropHeight })
        .resize(size, size, { fit: 'fill' })
        .raw()
        .toBuffer();
    const result = await liveness.run({
        [liveness.inputNames[0]]: pixelsToTensor(
            pixels,
            size,
            size,
            size,
            true,
        ),
    });
    const logits = result[liveness.outputNames[0]].data;
    const peak = Math.max(...logits);
    const scores = logits.map((score) => Math.exp(score - peak));

    return scores[1] / scores.reduce((sum, score) => sum + score, 0) >= 0.85;
}

function yaw(face) {
    const [rightEye, leftEye, nose] = face.points;
    const horizontal = leftEye[0] - rightEye[0];
    const vertical = leftEye[1] - rightEye[1];
    const separation = horizontal * horizontal + vertical * vertical;

    return (
        ((nose[0] - rightEye[0]) * horizontal +
            (nose[1] - rightEye[1]) * vertical) /
            separation -
        0.5
    );
}

function matches(template, capture) {
    if (typeof template !== 'string' || !template.startsWith(templatePrefix))
        return false;
    const stored = Buffer.from(template.slice(templatePrefix.length), 'base64');
    if (stored.length !== capture.length * 4) return false;

    let similarity = 0;
    for (let index = 0; index < capture.length; index++) {
        similarity += capture[index] * stored.readFloatLE(index * 4);
    }

    return similarity >= 0.5;
}

function serializeTemplate(values) {
    const bytes = Buffer.alloc(values.length * 4);
    values.forEach((value, index) => bytes.writeFloatLE(value, index * 4));

    return templatePrefix + bytes.toString('base64');
}

function json(response, status, payload) {
    response.writeHead(status, {
        'Content-Type': 'application/json',
        'Cache-Control': 'no-store',
    });
    response.end(JSON.stringify(payload));
}

async function readForm(request) {
    const chunks = [];
    let bytes = 0;
    for await (const chunk of request) {
        bytes += chunk.length;
        if (bytes > maxBodySize) return null;
        chunks.push(chunk);
    }

    try {
        return await new Response(Buffer.concat(chunks), {
            headers: { 'Content-Type': request.headers['content-type'] ?? '' },
        }).formData();
    } catch {
        return null;
    }
}

const token =
    process.env.DTR_FACE_VERIFICATION_TOKEN ||
    (await readFile(tokenPath, 'utf8')).trim();
if (!token || token.length < 32)
    throw new Error(
        'Set DTR_FACE_VERIFICATION_TOKEN to a private random value of at least 32 characters.',
    );
const expectedAuthorization = createHash('sha256')
    .update('Bearer ' + token)
    .digest();
let activeChecks = 0;

const server = createServer(
    { requestTimeout: 15_000, headersTimeout: 10_000 },
    async (request, response) => {
        if (
            request.method !== 'POST' ||
            !['/enroll', '/verify'].includes(request.url)
        ) {
            return json(response, 404, {});
        }

        const authorization = createHash('sha256')
            .update(request.headers.authorization ?? '')
            .digest();
        if (!timingSafeEqual(authorization, expectedAuthorization))
            return json(response, 401, {});
        if (activeChecks >= 4) return json(response, 503, {});

        activeChecks++;
        try {
            const form = await readForm(request);
            const capture = form?.get('capture');
            if (!(capture instanceof File) || capture.size > 5 * 1024 * 1024) {
                return json(response, 400, {});
            }

            const image = await decodeImage(
                Buffer.from(await capture.arrayBuffer()),
            );
            const face = image && (await findFace(image));
            const values = face && (await embedding(image, face));

            if (request.url === '/enroll') {
                return json(response, 200, {
                    template: values ? serializeTemplate(values) : null,
                });
            }

            const template = form.get('template');
            const direction = form.get('direction');
            const followup = form.get('followup');
            if (
                !(followup instanceof File) ||
                !['left', 'right'].includes(direction)
            ) {
                return json(response, 400, {});
            }

            if (!values || !matches(template, values)) {
                return json(response, 200, { matched: false, live: false });
            }

            const followupImage = await decodeImage(
                Buffer.from(await followup.arrayBuffer()),
            );
            const turnedFace = followupImage && (await findFace(followupImage));
            const turnedValues =
                turnedFace && (await embedding(followupImage, turnedFace));
            const matched = Boolean(
                turnedValues && matches(template, turnedValues),
            );
            const expectedTurn = direction === 'left' ? 1 : -1;
            const turned =
                matched &&
                Math.abs(yaw(face)) <= 0.24 &&
                expectedTurn * (yaw(turnedFace) - yaw(face)) >= 0.16;
            const live = turned && (await isLive(image, face));

            return json(response, 200, { matched, live });
        } catch {
            return json(response, 503, {});
        } finally {
            activeChecks--;
        }
    },
);

const port = Number(process.env.DTR_FACE_VERIFICATION_PORT || 8181);
server.listen(port, '127.0.0.1', () =>
    process.stdout.write(
        'Face verification is listening on 127.0.0.1:' + port + '\n',
    ),
);
