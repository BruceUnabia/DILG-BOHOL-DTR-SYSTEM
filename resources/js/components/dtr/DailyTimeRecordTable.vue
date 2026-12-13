<script setup lang="ts">
import type { DailyTimeRecordDay } from '@/types/dtr';

defineProps<{ rows: DailyTimeRecordDay[]; showFullDate: boolean }>();
</script>

<template>
    <div
        class="max-w-full overflow-x-auto"
        role="region"
        aria-label="Daily Time Record entries"
        tabindex="0"
    >
        <table
            class="w-full min-w-[38rem] border-collapse text-center text-sm [&_td]:border [&_td]:p-2 [&_th]:border [&_th]:p-2"
        >
            <thead class="bg-muted">
                <tr>
                    <th rowspan="2">Day</th>
                    <th colspan="2" scope="colgroup">A.M.</th>
                    <th colspan="2" scope="colgroup">P.M.</th>
                    <th colspan="2" scope="colgroup">Undertime</th>
                </tr>
                <tr>
                    <th>Arrival</th>
                    <th>Departure</th>
                    <th>Arrival</th>
                    <th>Departure</th>
                    <th>Hours</th>
                    <th>Minutes</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows" :key="row.date">
                    <th scope="row">
                        {{ showFullDate ? row.date : row.day }}
                    </th>
                    <td v-if="row.fullDay" colspan="4">
                        {{ row.fullDay }}
                    </td>
                    <template v-else>
                        <td v-if="row.morning" colspan="2">
                            {{ row.morning }}
                        </td>
                        <template v-else
                            ><td>{{ row.punches[0] }}</td>
                            <td>{{ row.punches[1] }}</td></template
                        >
                        <td v-if="row.afternoon" colspan="2">
                            {{ row.afternoon }}
                        </td>
                        <template v-else
                            ><td>{{ row.punches[2] }}</td>
                            <td>{{ row.punches[3] }}</td></template
                        >
                    </template>
                    <td></td>
                    <td></td>
                </tr>
                <tr>
                    <th colspan="5" class="text-right">TOTAL</th>
                    <td></td>
                    <td></td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
