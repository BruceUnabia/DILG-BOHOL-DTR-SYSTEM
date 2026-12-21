<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Printer } from '@lucide/vue';
import { onMounted, useTemplateRef } from 'vue';
import { Button } from '@/components/ui/button';

defineProps<{
    name: string;
    period: string;
    crossesMonth: boolean;
    rows: {
        height: number;
        cells: {
            value: string | number;
            style: string;
            width: number;
            height: number;
        }[];
    }[];
}>();

const paper = useTemplateRef('paper');
const copies = useTemplateRef('copies');

function clockTime(value: string | number) {
    return value ? String(value).split(' ')[0].padStart(5, '0') : '';
}

function printRecord() {
    if (!paper.value || !copies.value) return;

    // Long Official Business entries can make the rows taller than one sheet.
    const scale = Math.min(
        1,
        (paper.value.clientHeight - 2) / copies.value.offsetHeight,
    );
    copies.value.style.transform = `scale(${scale})`;
    window.print();
}

onMounted(async () => {
    await document.fonts.ready;
    printRecord();
});
</script>

<template>
    <main
        class="min-h-screen overflow-x-auto bg-muted p-4 print:min-h-0 print:overflow-visible print:bg-white print:p-0"
    >
        <Head :title="`DTR - ${name} - ${period}`" />
        <div
            class="mx-auto mb-4 flex max-w-[193mm] flex-wrap items-center justify-between gap-3 print:hidden"
        >
            <h1 class="text-sm font-medium">{{ name }} · {{ period }}</h1>
            <Button @click="printRecord"><Printer /> Print</Button>
        </div>
        <div
            ref="paper"
            class="paper mx-auto bg-white shadow print:shadow-none"
        >
            <div ref="copies" class="copies">
                <table v-for="copy in 2" :key="copy" :aria-hidden="copy === 2">
                    <colgroup>
                        <col :style="{ width: crossesMonth ? '10%' : '6%' }" />
                        <col span="6" />
                    </colgroup>
                    <tbody>
                        <tr
                            v-for="(row, index) in rows"
                            :key="index"
                            :style="{ height: row.height * 0.72 + 'pt' }"
                        >
                            <td
                                v-for="(cell, column) in row.cells"
                                :key="column"
                                :colspan="cell.width"
                                :rowspan="cell.height"
                                :class="'form-' + cell.style"
                            >
                                {{
                                    cell.style === 'time'
                                        ? clockTime(cell.value)
                                        : cell.value
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</template>

<style scoped>
@page {
    size: A4 portrait;
    margin: 8mm;
}

.paper {
    width: 193mm;
    height: 279mm;
    overflow: hidden;
    color: black;
    color-scheme: light;
    font:
        8pt/1.12 Calibri,
        Arial,
        sans-serif;
}

.copies {
    position: relative;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8mm;
    transform-origin: top center;
}

.copies::before {
    content: '';
    position: absolute;
    inset: 0 auto 0 50%;
    border-left: 0.5pt solid;
}

table {
    width: 100%;
    table-layout: fixed;
    border-collapse: collapse;
    text-align: center;
}

td {
    padding: 0 1pt;
    vertical-align: middle;
    overflow-wrap: anywhere;
}

.form-caption,
.form-hours,
.form-certification {
    font-size: 7pt;
    font-style: italic;
}

.form-caption {
    text-align: left;
}

.form-caption[colspan='2'],
.form-hours {
    font-size: 6pt;
}

.form-title {
    font-size: 11pt;
    font-weight: bold;
}

.form-name,
.form-verifier {
    font-weight: bold;
    font-size: 9pt;
}

.form-name,
.form-line,
.form-signature {
    border-bottom: 0.5pt solid;
}

.form-heading,
.form-time,
.form-activity,
.form-blank,
.form-total {
    border: 0.5pt solid;
    font-weight: bold;
}

.form-heading {
    font-size: 7pt;
}

.form-total {
    text-align: right;
    padding-right: 3pt;
}
</style>
