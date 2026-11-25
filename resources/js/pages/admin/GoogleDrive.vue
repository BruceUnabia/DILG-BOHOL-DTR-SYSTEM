<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    CheckCircle2,
    CircleAlert,
    HardDrive,
    PlugZap,
    Unplug,
} from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/dtr';
import { connect, disconnect, show, test } from '@/routes/admin/google-drive';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Google Drive', href: show() }] },
});

const props = defineProps<{
    configured: boolean;
    connected: boolean;
    usesEnvRefreshToken: boolean;
    connection: {
        account_email: string | null;
        connected_at: string;
        scopes: string | null;
    } | null;
    rootFolderId: string | null;
    rootFolderName: string;
    redirectUri: string | null;
    knownFolders: number;
    lastUpload: {
        processed_filename: string;
        drive_file_id: string;
        drive_folder_path: string | null;
        uploaded_at: string | null;
    } | null;
}>();

const testing = ref(false);

function runTest(): void {
    router.post(
        test.url(),
        {},
        {
            preserveScroll: true,
            onStart: () => (testing.value = true),
            onFinish: () => (testing.value = false),
        },
    );
}

function disconnectDrive(): void {
    if (
        window.confirm(
            'Disconnect Google Drive? Photos will stay in Drive, but new uploads will fail until reconnected.',
        )
    ) {
        router.post(disconnect.url());
    }
}

const steps = [
    {
        done: props.configured,
        text: 'Set GOOGLE_DRIVE_CLIENT_ID, GOOGLE_DRIVE_CLIENT_SECRET and GOOGLE_DRIVE_REDIRECT_URI in .env (see GOOGLE_DRIVE_SETUP.md).',
    },
    {
        done: props.connected,
        text: 'Click "Connect Google Drive" and approve access with the Google account that should own the photos.',
    },
    {
        done: !!props.rootFolderId,
        text: `Click "Test connection" to create or find the ${props.rootFolderName} folder.`,
    },
    {
        done: !!props.lastUpload,
        text: 'Record a time-out with a selfie, then run the weekly transfer (php artisan photos:transfer-to-drive) with the queue worker running (php artisan queue:work).',
    },
];
</script>

<template>
    <Head title="Google Drive" />

    <div class="flex max-w-4xl flex-col gap-6 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">
                Google Drive storage
            </h1>
            <p class="text-sm text-muted-foreground">
                Verification photos are uploaded to the connected account's
                Drive. Files and folders are created privately — nothing is
                shared publicly.
            </p>
        </div>

        <section class="rounded-xl border bg-card p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span
                        class="grid size-10 place-items-center rounded-lg"
                        :class="
                            connected
                                ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'
                                : 'bg-muted text-muted-foreground'
                        "
                    >
                        <HardDrive class="size-5" />
                    </span>
                    <div>
                        <p class="font-medium">
                            {{
                                connected
                                    ? 'Connected'
                                    : configured
                                      ? 'Not connected'
                                      : 'Not configured'
                            }}
                        </p>
                        <p class="text-sm text-muted-foreground">
                            <template v-if="connection?.account_email"
                                >{{ connection.account_email }} · since
                                {{
                                    formatDateTime(connection.connected_at)
                                }}</template
                            >
                            <template v-else-if="usesEnvRefreshToken"
                                >Using GOOGLE_DRIVE_REFRESH_TOKEN from
                                .env</template
                            >
                            <template v-else-if="configured"
                                >OAuth credentials found. Connect a Google
                                account.</template
                            >
                            <template v-else
                                >OAuth credentials are missing from
                                .env.</template
                            >
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-if="configured"
                        :variant="connected ? 'outline' : 'default'"
                        as-child
                    >
                        <a :href="connect.url()"
                            ><PlugZap />
                            {{
                                connected ? 'Reconnect' : 'Connect Google Drive'
                            }}</a
                        >
                    </Button>
                    <Button
                        v-if="connected"
                        variant="outline"
                        :disabled="testing"
                        @click="runTest"
                    >
                        {{ testing ? 'Testing…' : 'Test connection' }}
                    </Button>
                    <Button
                        v-if="connection"
                        variant="ghost"
                        class="text-red-600"
                        @click="disconnectDrive"
                        ><Unplug /> Disconnect</Button
                    >
                </div>
            </div>
        </section>

        <section class="rounded-xl border bg-card p-4">
            <h2 class="mb-3 text-sm font-semibold">Setup checklist</h2>
            <ol class="space-y-2">
                <li
                    v-for="(step, i) in steps"
                    :key="i"
                    class="flex gap-2 text-sm"
                >
                    <CheckCircle2
                        v-if="step.done"
                        class="mt-0.5 size-4 shrink-0 text-emerald-600"
                    />
                    <CircleAlert
                        v-else
                        class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                    />
                    <span
                        :class="
                            step.done
                                ? 'text-muted-foreground line-through'
                                : ''
                        "
                        >{{ step.text }}</span
                    >
                </li>
            </ol>
        </section>

        <section class="rounded-xl border bg-card p-4">
            <h2 class="mb-3 text-sm font-semibold">Configuration</h2>
            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                <dt class="text-muted-foreground">Redirect URI</dt>
                <dd class="font-mono text-xs break-all">
                    {{ redirectUri ?? '—' }}
                </dd>
                <dt class="text-muted-foreground">Access scope</dt>
                <dd class="font-mono text-xs break-all">
                    {{
                        connection?.scopes ??
                        'https://www.googleapis.com/auth/drive.file'
                    }}
                </dd>
                <dt class="text-muted-foreground">Root folder</dt>
                <dd>
                    {{ rootFolderName }}
                    <span
                        class="block font-mono text-xs break-all text-muted-foreground"
                        >{{ rootFolderId ?? 'not created yet' }}</span
                    >
                </dd>
                <dt class="text-muted-foreground">Folder structure</dt>
                <dd class="font-mono text-xs">
                    {{
                        rootFolderName
                    }}/YEAR/MONTH/EMPLOYEE_ID/DTR-00001_TIME-OUT.jpg
                </dd>
                <dt class="text-muted-foreground">Known folders</dt>
                <dd>{{ knownFolders }}</dd>
            </dl>
            <p class="mt-3 text-xs text-muted-foreground">
                The drive.file scope lets this app see only the files and
                folders it created itself. The redirect URI above must be
                registered exactly in Google Cloud Console.
            </p>
        </section>

        <section class="rounded-xl border bg-card p-4">
            <h2 class="mb-3 text-sm font-semibold">Last successful upload</h2>
            <dl
                v-if="lastUpload"
                class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm"
            >
                <dt class="text-muted-foreground">File</dt>
                <dd class="font-mono text-xs">
                    {{ lastUpload.processed_filename }}
                </dd>
                <dt class="text-muted-foreground">Folder</dt>
                <dd class="font-mono text-xs">
                    {{ lastUpload.drive_folder_path }}
                </dd>
                <dt class="text-muted-foreground">Drive file ID</dt>
                <dd class="font-mono text-xs break-all">
                    {{ lastUpload.drive_file_id }}
                </dd>
                <dt class="text-muted-foreground">Uploaded</dt>
                <dd>{{ formatDateTime(lastUpload.uploaded_at) }}</dd>
            </dl>
            <p v-else class="text-sm text-muted-foreground">
                No photo has been uploaded yet.
            </p>
        </section>
    </div>
</template>
