<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { RotateCcw, Search, SlidersHorizontal } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import type { RequestFilters } from '@/types/dtr';

const props = defineProps<{
    url: string;
    empty: boolean;
    filters: RequestFilters;
    corrections?: boolean;
    reviewCount?: number | null;
    workplaces?: { id: number; name: string }[];
}>();

const staff = computed(() => props.reviewCount !== undefined);
const expanded = ref(
    Boolean(
        props.filters.date_from ||
        props.filters.date_to ||
        props.filters.correction_type ||
        props.filters.workplace_id,
    ),
);
const draft = ref({ ...props.filters });
const updating = ref(false);
const failed = ref(false);
const active = computed(() => {
    const f = draft.value;
    return [
        f.recent,
        f.search,
        f.workplace_id,
        f.date_from,
        f.date_to,
        f.correction_type,
        !f.review && f.status,
    ].filter(Boolean).length;
});
const message = computed(() => {
    if (invalidRange.value) return 'Choose a valid work date range.';
    if (failed.value) return 'Unable to update requests. Try again.';
    if (updating.value) return 'Updating requests…';
    if (!props.empty) return '';
    if (active.value) return 'No requests match these filters.';
    if (props.filters.record)
        return 'No corrections for this attendance record.';
    return props.filters.review
        ? 'No requests need your review.'
        : 'No requests yet.';
});
const invalidRange = computed(() => {
    const { date_from, date_to } = draft.value;
    return date_from && date_to && date_from > date_to;
});
let timer: ReturnType<typeof setTimeout> | undefined;
let revision = 0;
onBeforeUnmount(() => clearTimeout(timer));
watch(
    () => props.filters,
    (filters) => {
        if (!updating.value && !invalidRange.value)
            draft.value = { ...filters };
    },
);

function apply(review = props.filters.review, clear = false) {
    clearTimeout(timer);
    timer = undefined;
    const current = ++revision;
    failed.value = false;
    if (clear) draft.value = { review };
    if (invalidRange.value) {
        updating.value = false;
        return;
    }
    updating.value = true;
    const values = draft.value;
    function showFailure() {
        if (current === revision) failed.value = true;
        return false;
    }
    router.get(
        props.url,
        {
            record: props.filters.record,
            recent: values.recent || undefined,
            review: review ? 1 : undefined,
            status: review ? undefined : values.status || undefined,
            search: values.search?.trim() || undefined,
            workplace_id: values.workplace_id || undefined,
            correction_type: values.correction_type || undefined,
            date_from: values.date_from || undefined,
            date_to: values.date_to || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onError: showFailure,
            onNetworkError: showFailure,
            onHttpException: showFailure,
            onFinish: () => {
                if (current === revision) updating.value = false;
            },
        },
    );
}

function search() {
    clearTimeout(timer);
    revision++;
    failed.value = false;
    updating.value = true;
    timer = setTimeout(() => apply(), 350);
}
</script>

<template>
    <div class="space-y-3 text-sm">
        <div v-if="reviewCount != null" class="flex gap-1 border-b">
            <button
                v-for="review in [true, false]"
                :key="String(review)"
                type="button"
                class="min-h-11 border-b-2 px-2 font-medium sm:px-4"
                :class="
                    filters.review === review
                        ? 'border-primary text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                :aria-pressed="filters.review === review"
                @click="apply(review, true)"
            >
                {{
                    review
                        ? 'Needs my review (' + reviewCount + ')'
                        : 'All requests'
                }}
            </button>
        </div>
        <form
            class="flex flex-wrap items-end gap-2"
            role="search"
            aria-label="Filter requests"
            @submit.prevent="apply()"
        >
            <label
                v-if="staff"
                class="relative min-w-0 flex-1 basis-full sm:basis-44"
            >
                <Search
                    class="absolute top-3.5 left-3 size-4 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    v-model="draft.search"
                    type="search"
                    maxlength="100"
                    aria-label="Employee name or ID"
                    placeholder="Employee name or ID"
                    class="h-11 w-full rounded-lg border bg-card pr-2 pl-9"
                    @input="search"
                />
            </label>
            <select
                v-if="!filters.review"
                v-model="draft.status"
                aria-label="Request status"
                class="h-11 min-w-0 flex-1 rounded-lg border bg-card px-2 sm:w-44 sm:flex-none"
                @change="apply()"
            >
                <option :value="undefined">All statuses</option>
                <template v-if="corrections">
                    <option v-if="!staff" value="awaiting">In progress</option>
                    <option value="pending">Awaiting review</option>
                    <option value="endorsed">Endorsed</option>
                    <option value="returned">Returned</option>
                </template>
                <option v-else value="awaiting">Awaiting</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
            </select>
            <button
                type="button"
                class="relative inline-flex min-h-11 w-11 shrink-0 items-center justify-center gap-2 rounded-lg border bg-card font-medium hover:bg-secondary min-[400px]:w-24 sm:w-28"
                :aria-label="
                    active ? 'Filters, ' + active + ' applied' : 'Filters'
                "
                title="Filters"
                :aria-expanded="expanded"
                @click="expanded = !expanded"
            >
                <SlidersHorizontal class="size-4" aria-hidden="true" />
                <span class="max-[400px]:sr-only">Filters</span>
                <span
                    v-if="active"
                    class="absolute -top-2 -right-1 grid size-5 place-items-center rounded-full bg-primary text-xs text-primary-foreground"
                    >{{ active }}</span
                >
            </button>
            <button
                type="button"
                aria-label="Clear filters"
                title="Clear filters"
                :disabled="!active && !failed"
                class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center gap-2 rounded-lg font-medium hover:bg-secondary disabled:text-muted-foreground disabled:opacity-60 disabled:hover:bg-transparent sm:px-2"
                @click="apply(filters.review, true)"
            >
                <RotateCcw class="size-4" aria-hidden="true" />
                <span class="hidden sm:inline">Clear filters</span>
            </button>
            <div
                v-show="expanded"
                class="grid w-full min-w-0 grid-cols-[repeat(auto-fit,minmax(min(100%,11rem),1fr))] gap-3 rounded-lg bg-muted/60 p-3 [&_label]:grid [&_label]:min-w-0 [&_label]:gap-1 [&_label]:text-xs [&_label]:font-medium [&_select]:w-full [&_select]:rounded-md [&_select]:border [&_select]:bg-card [&_select]:px-2 [&_select]:text-sm"
            >
                <label v-if="workplaces?.length"
                    >Workplace
                    <select
                        v-model="draft.workplace_id"
                        class="h-11"
                        @change="apply()"
                    >
                        <option :value="undefined">All workplaces</option>
                        <option
                            v-for="office in workplaces"
                            :key="office.id"
                            :value="office.id"
                        >
                            {{ office.name }}
                        </option>
                    </select>
                </label>
                <label v-if="corrections"
                    >Correction type
                    <select
                        v-model="draft.correction_type"
                        class="h-11"
                        @change="apply()"
                    >
                        <option :value="undefined">All types</option>
                        <option value="missing_time_in">Missing time-in</option>
                        <option value="missing_time_out">
                            Missing time-out
                        </option>
                        <option value="incorrect_attendance">
                            Incorrect attendance
                        </option>
                        <option value="duplicate_attendance">
                            Duplicate attendance
                        </option>
                    </select>
                </label>
                <label
                    >Work date from
                    <input
                        v-model="draft.date_from"
                        type="date"
                        class="h-11 w-full min-w-0 rounded-md border bg-card px-2 text-sm"
                        @change="apply()"
                    />
                </label>
                <label
                    >Work date to
                    <input
                        v-model="draft.date_to"
                        :aria-invalid="invalidRange ? true : undefined"
                        :aria-describedby="
                            invalidRange ? 'work-date-error' : undefined
                        "
                        type="date"
                        class="h-11 w-full min-w-0 rounded-md border bg-card px-2 text-sm"
                        @change="apply()"
                    />
                </label>
            </div>
            <p
                v-if="invalidRange"
                id="work-date-error"
                role="alert"
                class="w-full text-destructive"
            >
                The end date must be on or after the start date.
            </p>
        </form>
        <button
            v-if="failed"
            type="button"
            class="min-h-11 underline"
            @click="apply()"
        >
            Retry filters
        </button>
        <slot :message="message" />
    </div>
</template>
