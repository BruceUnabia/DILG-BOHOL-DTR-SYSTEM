export type OfficialBusinessStatus = 'awaiting' | 'approved' | 'rejected';

export type GeofenceStatus = 'within' | 'outside' | 'unverified';
export type AttendanceTypeValue = 'time_in' | 'time_out';
export type LocationSource = 'gps' | 'simulated' | 'none';
export type UploadStatus =
    | 'awaiting_upload'
    | 'uploading'
    | 'uploaded'
    | 'failed';
export type ReviewStatus = 'pending_review' | 'verified' | 'flagged';
export type RequestStatus =
    | 'pending'
    | 'endorsed'
    | 'returned'
    | 'approved'
    | 'rejected';

export type DashboardStats = {
    totalEmployees: number;
    todayTimeIns: number;
    todayTimeOuts: number;
    currentlyClockedIn: number;
    outsideToday: number;
    unverifiedToday: number;
    pendingCorrections: number;
    pendingAccessCodes: number | null;
    pendingOutsideWork: number;
};

export type AttendanceSummary = {
    id: number;
    transaction_number: string;
    type: AttendanceTypeValue;
    type_label: string;
    source: 'scan' | 'correction';
    recorded_at: string;
    effective_at: string;
    is_adjusted: boolean;
    voided_at: string | null;
    workplace?: { id: number; name: string };
    employee?: {
        id: number;
        employee_code: string;
        full_name: string;
        assigned_office?: string | null;
    };
    has_time_out?: boolean;
    missing_time_out?: boolean;
    latest_correction_status?: RequestStatus | null;
};

export type AttendanceRecord = AttendanceSummary & {
    photo_location?: string;
    latitude: number | null;
    longitude: number | null;
    gps_accuracy_meters: number | null;
    distance_meters: number | null;
    geofence_radius_meters: number;
    geofence_status: GeofenceStatus;
    location_source: LocationSource;
    is_simulated: boolean;
    location_error: string | null;
    void_reason: string | null;
};

export type CorrectionRequest = {
    original_time?: string | null;
    rejection_reason?: string | null;
    review_stage?: string | null;
    work_date?: string | null;
    can_review?: boolean;
    can_return?: boolean;
    id: number;
    type: string;
    type_label: string;
    reason: string;
    proposed_time: string | null;
    proposed_end_time: string | null;
    original_values?: Record<string, unknown> | null;
    paired_time?: string | null;
    status: RequestStatus;
    review_notes?: string | null;
    reviewed_at?: string | null;
    endorser?: string | null;
    endorsed_at?: string | null;
    endorsement_notes?: string | null;
    created_at: string | null;
    attendance_record?: (AttendanceSummary & Partial<AttendanceRecord>) | null;
    resulting_attendance_record_id: number | null;
    employee?: {
        id: number;
        employee_code: string;
        full_name: string;
        assigned_office?: string | null;
    };
    reviewer?: string | null;
};

export type Workplace = {
    id: number;
    name: string;
    address?: string | null;
    latitude: number;
    longitude: number;
    geofence_radius_meters: number;
    max_gps_accuracy_meters?: number;
    is_active?: boolean;
    attendance_records_count?: number;
};

export type RequestFilters = {
    recent?: string | number;
    request_id?: string | number;
    review: boolean;
    record?: string | number;
    search?: string;
    status?: string;
    workplace_id?: number | string;
    correction_type?: string;
    date_from?: string;
    date_to?: string;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

/** Laravel paginator serialised directly (LengthAwarePaginator::toArray). */
export type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    from: number | null;
    to: number | null;
    total: number;
    current_page: number;
    last_page: number;
};

/** Paginated API resource collection (data + links/meta). */
export type ResourcePage<T> = {
    data: T[];
    meta: {
        links: PaginationLink[];
        from: number | null;
        to: number | null;
        total: number;
        current_page: number;
        last_page: number;
    };
};

export type DailyTimeRecordDay = {
    evidence?: {
        id: number;
        transaction: string;
        type: string;
        source: string;
        recorded: string;
        effective: string;
        workplace: string;
        distance: number | null;
        photo: string | null;
    }[];
    day: number;
    date: string;
    punches: [string, string, string, string];
    morning: string | null;
    afternoon: string | null;
    fullDay: string | null;
};

export type PersonalRequest = {
    id: number;
    status: RequestStatus | 'awaiting';
    type_label?: string;
    activity_name?: string;
    work_date?: string | null;
    work_end_date?: string | null;
    period?: string;
    location?: string;
    created_at: string | null;
    endorsed_at?: string | null;
    reviewed_at?: string | null;
    review_stage?: string | null;
    rejection_reason?: string | null;
    reason: string;
};
