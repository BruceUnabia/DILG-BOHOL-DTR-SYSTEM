<script setup lang="ts">
import { ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { formatDateTime } from '@/lib/dtr';

const props = defineProps<{
    log: {
        message: string;
        action: string;
        subject?: string | null;
        old_values: Record<string, unknown> | null;
        new_values: Record<string, unknown> | null;
    };
}>();

const fields = computed(() => {
    const before = props.log.old_values ?? {};
    const after = props.log.new_values ?? {};
    return [...new Set([...Object.keys(before), ...Object.keys(after)])];
});

function fieldName(key: string): string {
    const name = key
        .replaceAll('_', ' ')
        .replace(/\bid\b/g, 'ID')
        .replace(/\bgps\b/g, 'GPS');
    return name.charAt(0).toUpperCase() + name.slice(1);
}

function display(value: unknown): string {
    if (value === undefined) return '\u2014';
    if (value === null) return 'Not set';
    if (typeof value === 'boolean') return value ? 'Yes' : 'No';
    if (typeof value === 'object') return JSON.stringify(value);
    if (
        typeof value === 'string' &&
        /^\d{4}-\d{2}-\d{2}T/.test(value) &&
        Number.isFinite(Date.parse(value))
    )
        return formatDateTime(value);
    return String(value);
}
</script>

<template>
    <details class="group">
        <summary
            class="flex min-h-10 cursor-pointer list-none items-center gap-3 rounded-md py-1 focus-visible:ring-2 focus-visible:ring-ring [&::-webkit-details-marker]:hidden"
        >
            <span class="min-w-0 flex-1 font-medium wrap-anywhere">{{
                log.message
            }}</span>
            <span
                class="flex shrink-0 items-center gap-1 text-xs font-medium text-primary"
            >
                <span class="hidden sm:inline">Details</span>
                <ChevronRight
                    class="size-4 group-open:rotate-90"
                    aria-hidden="true"
                />
            </span>
        </summary>
        <div
            class="my-2 space-y-2 rounded-lg border bg-muted/40 p-3 text-xs wrap-anywhere"
        >
            <p class="text-muted-foreground">
                {{ log.subject }}{{ log.subject ? ' \u00b7 ' : ''
                }}{{ log.action }}
            </p>
            <table v-if="fields.length" class="w-full table-fixed text-left">
                <thead>
                    <tr class="text-muted-foreground">
                        <th scope="col">Field</th>
                        <th scope="col">Before</th>
                        <th scope="col">After</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="field in fields"
                        :key="field"
                        class="border-t align-top [&>*]:py-1.5 [&>*]:pr-2"
                    >
                        <th scope="row" class="font-medium">
                            {{ fieldName(field) }}
                        </th>
                        <td class="whitespace-pre-wrap">
                            {{ display(log.old_values?.[field]) }}
                        </td>
                        <td class="whitespace-pre-wrap">
                            {{ display(log.new_values?.[field]) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </details>
</template>
