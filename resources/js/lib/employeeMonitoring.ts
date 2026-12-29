export const metrics = [
    { key: 'issued', label: 'Codes issued', view: 'issued' },
    { key: 'used', label: 'Codes used', view: 'used' },
    { key: 'outside', label: 'Entries outside the workplace', view: 'outside' },
    { key: 'outside_days', label: 'Days outside', view: 'outside' },
    { key: 'corrections', label: 'Corrections', view: 'corrections' },
    { key: 'unverified', label: 'Unverified GPS', view: 'unverified' },
] as const;

export type Metric = (typeof metrics)[number]['key'];
export type Counts = Record<Metric, number>;
export type MonitoringFilters = {
    month: string;
    date_from?: string;
    date_to?: string;
    workplace_id?: number | string | null;
    search?: string | null;
    sort: 'full_name' | Metric;
    direction: 'asc' | 'desc';
    page?: number | string;
};
export type MonitoredEmployee = {
    id: number;
    name: string;
    code: string;
    workplace: string | null;
    active: boolean;
};
export function periodLabel(filters: MonitoringFilters): string {
    if (filters.date_from && filters.date_to) {
        const formatDay = new Intl.DateTimeFormat('en-PH', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            timeZone: 'UTC',
        });
        return [filters.date_from, filters.date_to]
            .map((day) => formatDay.format(new Date(day + 'T00:00:00Z')))
            .join(' – ');
    }
    const date = new Date(filters.month + '-01T00:00:00Z');
    return date.toLocaleDateString('en-PH', {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    });
}
