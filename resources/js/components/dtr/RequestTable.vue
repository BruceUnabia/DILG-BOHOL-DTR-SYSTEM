<script setup lang="ts">
import RequestFilters from '@/components/dtr/RequestFilters.vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import type { Paginated, RequestFilters as HistoryFilters } from '@/types/dtr';

defineProps<{
    url: string;
    filters: HistoryFilters;
    reviewCount?: number | null;
    workplaces?: { id: number; name: string }[];
    pagination: Pick<Paginated<unknown>, 'from' | 'to' | 'total' | 'links'>;
    corrections?: boolean;
}>();
</script>

<template>
    <RequestFilters
        v-slot="{ message }"
        :url="url"
        :filters="filters"
        :empty="pagination.total === 0"
        :corrections="corrections"
        :review-count="reviewCount"
        :workplaces="workplaces"
    >
        <p class="sr-only" role="status" aria-atomic="true">
            {{
                message ||
                `Showing ${pagination.from} to ${pagination.to} of ${pagination.total} requests.`
            }}
        </p>
        <div class="overflow-hidden rounded-xl border bg-card">
            <table class="w-full table-fixed text-left text-sm max-lg:block">
                <caption class="sr-only">
                    {{
                        corrections
                            ? 'Attendance corrections'
                            : 'Official Business submissions'
                    }}
                </caption>
                <thead
                    class="border-b bg-muted/60 text-xs text-muted-foreground max-lg:sr-only"
                >
                    <tr>
                        <th
                            v-if="reviewCount !== undefined"
                            scope="col"
                            class="w-[26%]"
                        >
                            Employee
                        </th>
                        <th scope="col" class="w-[18%]">Work date</th>
                        <th scope="col">
                            {{
                                corrections
                                    ? 'Correction'
                                    : reviewCount === undefined
                                      ? 'Activity'
                                      : 'Activity and location'
                            }}
                        </th>
                        <th
                            v-if="reviewCount === undefined"
                            scope="col"
                            class="w-[20%]"
                        >
                            Filed
                        </th>
                        <th scope="col" class="w-40 xl:w-44">Status</th>
                        <th scope="col" class="w-26 text-center xl:w-28">
                            Action
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y max-lg:block">
                    <tr v-if="message" class="max-lg:block">
                        <td
                            colspan="5"
                            class="px-4 py-10 text-center text-muted-foreground max-lg:block"
                        >
                            <slot name="empty" :message="message"
                                ><span>{{ message }}</span></slot
                            >
                        </td>
                    </tr>
                    <slot v-else />
                </tbody>
            </table>
        </div>
        <PaginationLinks
            v-if="!message"
            :links="pagination.links"
            :from="pagination.from"
            :to="pagination.to"
            :total="pagination.total"
        />
    </RequestFilters>
</template>

<style scoped>
thead th {
    padding: 0.75rem var(--cell-padding);
    font-weight: 600;
}
:slotted(tr) {
    overflow-wrap: anywhere;
}
:slotted(tr:hover) {
    background: var(--muted);
}
@media (min-width: 64rem) {
    table {
        --cell-padding: 0.625rem;
    }
    :slotted(tr > *) {
        padding: 0.875rem var(--cell-padding);
    }
}
@media (min-width: 80rem) {
    table {
        --cell-padding: 1rem;
    }
}
@media (width < 64rem) {
    :slotted(tr) {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: center;
        gap: 0.5rem;
        padding: 1rem;
    }
    :slotted(tr > :nth-child(-n + 3)) {
        grid-column: 1 / -1;
    }
    :slotted(tr > :last-child) {
        justify-self: end;
    }
}
</style>
