<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { ExternalLink, Eye, RefreshCw } from '@lucide/vue';
import { reactive } from 'vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import UploadStatusBadge from '@/components/dtr/UploadStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/dtr';
import { show } from '@/routes/admin/attendance';
import { index, retry } from '@/routes/admin/photos';
import type { AttendancePhoto, Paginated } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Drive Uploads', href: index() }] },
});

type PhotoRow = AttendancePhoto & {
    employee: string;
    transaction_number: string;
    attendance_time: string;
};

const props = defineProps<{
    photos: Paginated<PhotoRow>;
    filters: {
        upload_status?: string;
        review_status?: string;
        search?: string;
    };
}>();

const filters = reactive({
    upload_status: props.filters.upload_status ?? '',
    review_status: props.filters.review_status ?? '',
    search: props.filters.search ?? '',
});

watchDebounced(
    filters,
    () => {
        const query = Object.fromEntries(
            Object.entries(filters).filter(([, value]) => value !== ''),
        );
        router.get(index.url(), query, { preserveState: true, replace: true });
    },
    { debounce: 350, deep: true },
);

function retryUpload(photo: PhotoRow): void {
    router.post(retry.url(photo.id), {}, { preserveScroll: true });
}

function refresh(): void {
    router.reload({ only: ['photos'] });
}

const selectClass =
    'h-9 rounded-md border border-input bg-transparent px-2 text-sm';
</script>

<template>
    <Head title="Google Drive uploads" />

    <div class="flex flex-col gap-4 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Google Drive upload history
                </h1>
                <p class="text-sm text-muted-foreground">
                    "Uploaded" is only set after Drive returned a file ID and a
                    checksum matching the local file.
                </p>
            </div>
            <Button variant="outline" size="sm" @click="refresh"
                ><RefreshCw /> Refresh</Button
            >
        </div>

        <div class="flex flex-wrap gap-2 rounded-xl border bg-card p-3">
            <Input
                v-model="filters.search"
                placeholder="Employee, filename or Drive file ID"
                class="w-72"
            />
            <select
                v-model="filters.upload_status"
                :class="selectClass"
                aria-label="Upload status"
            >
                <option value="">Any upload status</option>
                <option value="awaiting_upload">Awaiting Upload</option>
                <option value="uploading">Uploading</option>
                <option value="uploaded">Uploaded</option>
                <option value="failed">Failed</option>
            </select>
            <select
                v-model="filters.review_status"
                :class="selectClass"
                aria-label="Review status"
            >
                <option value="">Any review status</option>
                <option value="pending_review">Pending Review</option>
                <option value="verified">Verified</option>
                <option value="flagged">Flagged</option>
            </select>
        </div>

        <div class="overflow-x-auto rounded-xl border bg-card">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2 font-medium">Employee</th>
                        <th class="px-3 py-2 font-medium">Transaction</th>
                        <th class="px-3 py-2 font-medium">Original file</th>
                        <th class="px-3 py-2 font-medium">Processed file</th>
                        <th class="px-3 py-2 font-medium">Drive folder</th>
                        <th class="px-3 py-2 font-medium">Drive file ID</th>
                        <th class="px-3 py-2 font-medium">Status</th>
                        <th class="px-3 py-2 font-medium">Uploaded at</th>
                        <th class="px-3 py-2 font-medium">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="photos.data.length === 0">
                        <td
                            colspan="9"
                            class="px-3 py-8 text-center text-muted-foreground"
                        >
                            No photos yet.
                        </td>
                    </tr>
                    <tr
                        v-for="photo in photos.data"
                        :key="photo.id"
                        class="align-top hover:bg-muted/30"
                    >
                        <td class="px-3 py-2">{{ photo.employee }}</td>
                        <td class="px-3 py-2">
                            <Link
                                :href="show(photo.attendance_record_id)"
                                class="font-mono text-primary hover:underline"
                                >{{ photo.transaction_number }}</Link
                            >
                            <div class="text-[11px] text-muted-foreground">
                                {{ formatDateTime(photo.attendance_time) }}
                            </div>
                        </td>
                        <td
                            class="max-w-40 px-3 py-2 font-mono text-xs break-all"
                        >
                            {{ photo.original_filename }}
                        </td>
                        <td class="px-3 py-2 font-mono text-xs">
                            {{ photo.processed_filename }}
                        </td>
                        <td class="px-3 py-2 font-mono text-xs">
                            {{ photo.drive_folder_path ?? '—' }}
                        </td>
                        <td
                            class="max-w-44 px-3 py-2 font-mono text-xs break-all"
                        >
                            {{ photo.drive_file_id ?? '—' }}
                        </td>
                        <td class="px-3 py-2">
                            <div class="flex flex-col gap-1">
                                <UploadStatusBadge
                                    :status="photo.upload_status"
                                />
                                <UploadStatusBadge
                                    :status="photo.review_status"
                                />
                            </div>
                            <p
                                v-if="photo.last_upload_error"
                                class="mt-1 max-w-56 text-[11px] text-red-600"
                            >
                                {{ photo.last_upload_error }}
                            </p>
                            <p class="text-[11px] text-muted-foreground">
                                {{ photo.upload_attempts }} attempt(s)
                            </p>
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ formatDateTime(photo.uploaded_at) }}
                        </td>
                        <td class="px-3 py-2">
                            <div class="flex gap-1">
                                <Button
                                    variant="ghost"
                                    size="icon-sm"
                                    as-child
                                    title="View in app"
                                >
                                    <Link
                                        :href="show(photo.attendance_record_id)"
                                        ><Eye
                                    /></Link>
                                </Button>
                                <Button
                                    v-if="photo.drive_web_view_link"
                                    variant="ghost"
                                    size="icon-sm"
                                    as-child
                                    title="Open in Google Drive"
                                >
                                    <a
                                        :href="photo.drive_web_view_link"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        ><ExternalLink
                                    /></a>
                                </Button>
                                <Button
                                    v-if="
                                        photo.upload_status !== 'uploaded' &&
                                        photo.upload_status !== 'uploading'
                                    "
                                    variant="ghost"
                                    size="icon-sm"
                                    title="Retry upload"
                                    @click="retryUpload(photo)"
                                >
                                    <RefreshCw />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <PaginationLinks
            :links="photos.links"
            :from="photos.from"
            :to="photos.to"
            :total="photos.total"
        />
    </div>
</template>
