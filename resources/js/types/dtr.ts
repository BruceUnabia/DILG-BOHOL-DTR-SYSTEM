export type GeofenceStatus = 'within' | 'outside' | 'unverified';
export type AttendanceTypeValue = 'time_in' | 'time_out';
export type LocationSource = 'gps' | 'simulated' | 'none';
export type UploadStatus =
    | 'awaiting_upload'
    | 'uploading'
    | 'uploaded'
    | 'failed';
export type ReviewStatus = 'pending_review' | 'verified' | 'flagged';
export type RequestStatus = 'pending' | 'endorsed' | 'approved' | 'rejected';

export type AttendancePhoto = {
    id: number;
    attendance_record_id: number;
    original_filename: string;
    processed_filename: string;
    mime_type: string;
    file_size: number;
    width: number;
    height: number;
    sha256: string;
    received_at: string;
    upload_status: UploadStatus;
    upload_status_label: string;
    review_status: ReviewStatus;
    review_status_label: string;
    drive_file_id: string | null;
    drive_folder_id: string | null;
    drive_folder_path: string | null;
    uploaded_at: string | null;
    upload_attempts: number;
    last_upload_error?: string | null;
    drive_web_view_link?: string | null;
    reviewed_at: string | null;
    review_notes: string | null;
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
    employee?: { id: number; employee_code: string; full_name: string };
    has_time_out?: boolean;
};

export type AttendanceRecord = AttendanceSummary & {
    face_verified_at: string | null;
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
    photo?: AttendancePhoto | null;
};

export type CorrectionRequest = {
    id: number;
    type: string;
    type_label: string;
    reason: string;
    proposed_time: string | null;
    proposed_end_time: string | null;
    proposed_details: string | null;
    original_values?: Record<string, unknown> | null;
    status: RequestStatus;
    review_notes?: string | null;
    reviewed_at?: string | null;
    endorser?: string | null;
    endorsed_at?: string | null;
    endorsement_notes?: string | null;
    created_at: string | null;
    attendance_record?: (AttendanceSummary & Partial<AttendanceRecord>) | null;
    resulting_attendance_record_id: number | null;
    employee?: { id: number; employee_code: string; full_name: string };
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
