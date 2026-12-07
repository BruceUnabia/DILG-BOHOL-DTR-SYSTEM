import { createHash, randomBytes } from 'node:crypto';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

export const tokenPath = resolve('storage/app/private/face-verification.key');

const zoo =
    'https://media.githubusercontent.com/media/opencv/opencv_zoo/48b10fa505aeb51fbd127fc60a5c660040e823b7/models';

export const modelDirectory = resolve(
    process.env.DTR_FACE_MODEL_DIRECTORY || 'storage/app/private/face-models',
);

export const faceModels = {
    detector: {
        file: 'yunet.onnx',
        url: zoo + '/face_detection_yunet/face_detection_yunet_2023mar.onnx',
        sha256: '8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4',
    },
    recognizer: {
        file: 'sface.onnx',
        url:
            zoo + '/face_recognition_sface/face_recognition_sface_2021dec.onnx',
        sha256: '0ba9fbfa01b5270c96627c4ef784da859931e02f04419c829e83484087c34e79',
    },
    liveness: {
        file: 'minifasnet.onnx',
        url: 'https://github.com/yakhyo/face-anti-spoofing/releases/download/weights/MiniFASNetV2.onnx',
        sha256: 'b32929adc2d9c34b9486f8c4c7bc97c1b69bc0ea9befefc380e4faae4e463907',
    },
};

function validModel(contents, model) {
    return createHash('sha256').update(contents).digest('hex') === model.sha256;
}

export async function readModel(model) {
    const contents = await readFile(resolve(modelDirectory, model.file));
    if (!validModel(contents, model)) {
        throw new Error('Checksum mismatch for ' + model.file);
    }

    return contents;
}

async function downloadModels() {
    await mkdir(modelDirectory, { recursive: true });
    for (const model of Object.values(faceModels)) {
        try {
            await readModel(model);
            continue;
        } catch (error) {
            if (error.code && error.code !== 'ENOENT') throw error;
        }

        const response = await fetch(model.url, {
            signal: AbortSignal.timeout(120_000),
        });
        if (!response.ok) {
            throw new Error(
                'Download failed for ' +
                    model.file +
                    ' with status ' +
                    response.status,
            );
        }
        const contents = Buffer.from(await response.arrayBuffer());
        if (!validModel(contents, model)) {
            throw new Error('Checksum mismatch for ' + model.file);
        }
        await writeFile(resolve(modelDirectory, model.file), contents);
        process.stdout.write('Installed ' + model.file + '\n');
    }

    if (!process.env.DTR_FACE_VERIFICATION_TOKEN) {
        await mkdir(resolve(tokenPath, '..'), { recursive: true });
        try {
            await writeFile(tokenPath, randomBytes(32).toString('hex'), {
                flag: 'wx',
                mode: 0o600,
            });
        } catch (error) {
            if (error.code !== 'EEXIST') throw error;
        }
    }
}

if (
    process.argv[1] &&
    import.meta.url === pathToFileURL(process.argv[1]).href
) {
    await downloadModels();
}
