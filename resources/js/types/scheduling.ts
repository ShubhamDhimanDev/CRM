import type { CursorPaginated } from './access';
import type {
    CustomFieldFormValues,
    CustomFieldLayoutItem,
} from './custom-fields';
import type { ListOption } from './lists';

export type BookingStatus = 'scheduled' | 'completed' | 'cancelled';

/** Times are texts of the server, in the timezone of the business. */
export type BookingWindow = {
    /** `HH:MM`, which names the window on its day. */
    start: string;
    startLabel: string;
    endLabel: string;
};

export type BookingDay = {
    date: string;
    label: string;
    isToday: boolean;
    /** Empty on a closed day. */
    windows: BookingWindow[];
};

/** A free window, by its place in the windows of its day. */
export type FreeWindow = { technicianId: number; date: string; index: number };

export type WindowChoices = {
    /** The first day shown. */
    from: string;
    /** Null while the first day is today. */
    previous: string | null;
    next: string;
    days: BookingDay[];
    free: FreeWindow[];
    technicians: { id: number; name: string }[];
    maxWindows: number;
};

/** A technician and time in a form. */
export type BookingSlotValues = {
    technician_id: number | null;
    date: string;
    /** The start of the first window. */
    window: string;
    windows: number;
};

export type BookingDetailValues = {
    address_line1: string | null;
    address_line2: string | null;
    locality: string | null;
    postcode: string | null;
    notes: string | null;
};

export type BookJobPageProps = {
    deal: { id: number; title: string; customer: string };
    details: BookingDetailValues;
    choices: WindowChoices;
    /** What was picked in the calendar. */
    chosen: { technicianId: number; date: string; start: string } | null;
};

export type MoveJobPageProps = {
    booking: {
        id: number;
        title: string;
        time: string;
        technician: { id: number; name: string };
    };
    choices: WindowChoices;
};

/** A job in a list of jobs. */
/** The technician left for the job; times are in the timezone of the business. */
export type OnTheWay = { since: string; arrival: string | null };

export type JobRow = {
    id: number;
    title: string;
    status: BookingStatus;
    day: string;
    date: string;
    window: string;
    address: string | null;
    /** Opens the maps app of a phone. */
    directionsUrl: string | null;
    customer: string;
    phone: string | null;
    notes: string | null;
    canComplete: boolean;
    onTheWay: OnTheWay | null;
    /** Whether a message can reach the customer. */
    isReachable: boolean;
};

/** The open jobs of a day in Google Maps. */
export type JobRoute = {
    url: string;
    stops: number;
    /** Jobs without an address, or too many for one route. */
    leftOut: number;
};

export type MyJobsPageProps = {
    today: string;
    jobs: JobRow[];
    /** Through the jobs of today; null when there is no address. */
    route: JobRoute | null;
    /** Jobs of today that are done. */
    done: JobRow[];
    /** Jobs of earlier days that are neither done nor cancelled. */
    late: JobRow[];
};

export type JobChecklistItem = {
    label: string;
    doneAt: string | null;
    doneBy: string | null;
};

export type JobPhoto = {
    id: number;
    width: number;
    height: number;
    addedAt: string | null;
    addedBy: string | null;
};

/** What the technician records on a job (DES-0022). */
export type JobSheet = {
    checklist: JobChecklistItem[];
    photos: JobPhoto[];
    photosMax: number;
    signature: {
        name: string | null;
        statement: string | null;
        signedAt: string | null;
    } | null;
    /** What the customer signs. */
    statement: string;
    /** What the settings still ask for, in words. */
    missing: string[];
};

export type BookingPageData = JobRow & {
    /** The message that the technician is on the way; null when there is none. */
    onTheWayMessage: 'queued' | 'sent' | 'failed' | 'skipped' | null;
    sheet: JobSheet;
    technician: { id: number; name: string };
    vehicle: string | null;
    owner: string | null;
    deal: { id: number; title: string; canView: boolean };
    contact: {
        id: number;
        displayName: string;
        phone: string | null;
        canView: boolean;
    };
    details: BookingDetailValues;
    /** How often it was moved. */
    moves: number;
    createdAt: string | null;
    createdBy: string | null;
    completedAt: string | null;
    completedBy: string | null;
    completionNote: string | null;
    cancelledAt: string | null;
    cancelledBy: string | null;
    cancelReason: string | null;
    customFields: CustomFieldFormValues;
};

export type BookingPageProps = {
    booking: BookingPageData;
    customFieldLayout: CustomFieldLayoutItem[];
    can: { update: boolean; complete: boolean };
};

type CalendarEntry = {
    technicianId: number;
    date: string;
    startsAt: string;
    /** Null for the whole day. */
    window: string | null;
};

export type CalendarBooking = CalendarEntry & {
    id: number;
    status: BookingStatus;
    title: string;
    contact: string;
    locality: string | null;
};

export type CalendarBlock = CalendarEntry & { reason: string | null };

export type CalendarTechnician = {
    id: number;
    name: string;
    colour: string | null;
};

export type Calendar = {
    view: 'day' | 'week';
    date: string;
    today: string;
    previous: string;
    next: string;
    label: string;
    days: BookingDay[];
    technicians: CalendarTechnician[];
    /** The ids of the technicians that are not filtered out. */
    shown: number[];
    withCancelled: boolean;
    bookings: CalendarBooking[];
    /** Jobs the user cannot see. */
    busy: CalendarEntry[];
    blocks: CalendarBlock[];
    free: FreeWindow[];
};

export type CalendarPageProps = { calendar: Calendar; canBook: boolean };

export type TechnicianBlock = {
    id: number;
    label: string;
    reason: string | null;
    isAllDay: boolean;
    startsOn: string;
    startsTime: string;
    endsOn: string;
    endsTime: string;
};

export type TechnicianSummary = {
    /** The id of the technician, not of the user. */
    id: number;
    name: string;
    email: string;
    colour: string | null;
    isActive: boolean;
    isUserActive: boolean;
    /** The usual one. */
    vehicle: { id: number; name: string } | null;
    blocks: TechnicianBlock[];
};

export type TechniciansPageProps = {
    technicians: TechnicianSummary[];
    /** Active users who are no technicians yet. */
    users: ListOption[];
    /** Vehicles in use. */
    vehicles: ListOption[];
};

export type VehicleSummary = {
    id: number;
    name: string;
    registration: string | null;
    isActive: boolean;
    /** Whose usual one it is. */
    technicians: string[];
};

export type VehiclesPageProps = { vehicles: VehicleSummary[] };

export type DispatchJob = {
    id: number;
    title: string;
    customer: string;
    status: BookingStatus;
    window: string;
    onTheWay: OnTheWay | null;
    address: string | null;
    /** Chosen for this job; null for the usual one of the technician. */
    vehicleId: number | null;
    vehicle: string | null;
    /** Somebody else who has the vehicle at the same time. */
    vehicleAlsoWith: string | null;
    canChange: boolean;
};

export type DispatchTechnician = CalendarTechnician & {
    canGetJobs: boolean;
    /** The usual one. */
    vehicle: string | null;
    jobs: DispatchJob[];
    route: JobRoute | null;
    /** When they are away or have a job the user cannot see, in words. */
    unavailable: string[];
};

export type DispatchBoard = {
    date: string;
    today: string;
    previous: string;
    next: string;
    label: string;
    technicians: DispatchTechnician[];
    vehicles: ListOption[];
};

export type DispatchPageProps = {
    board: DispatchBoard;
    hasMap: boolean;
    /** Where the user can connect a map service, while none is. */
    connectMapUrl: string | null;
};

export type MapPlace = {
    latitude: number;
    longitude: number;
    /** False when only the street or the town was found. */
    isExact: boolean;
};

/** Where the jobs of a day are. */
export type DispatchMapPlaces = {
    date: string;
    /** Jobs that were looked up; without a place, the address is unknown. */
    places: { jobId: number; place: MapPlace | null }[];
    business: MapPlace | null;
    /** Addresses that are not looked up yet. */
    pending: number;
    /** The map service gave no answer. */
    failed: boolean;
};

export type MapSetup = { browserKey: string; mapId: string };

export type DispatchMapPageProps = {
    board: DispatchBoard;
    setup: MapSetup;
    /** Loaded after the page; of the day before while a new day loads. */
    map?: DispatchMapPlaces;
};

export type BusinessHoursValues = {
    /** Monday (1) first. */
    days: { weekday: number; is_open: boolean; open: string; close: string }[];
};

export type BookingWindowsValues = {
    length_minutes: number;
    capacity_per_technician: number;
    max_windows_per_booking: number;
    lead_time_minutes: number;
    closed_dates: string[];
};

export type JobSheetValues = {
    checklist: string[];
    signature_statement: string;
    asks_checklist: boolean;
    asks_photo: boolean;
    asks_signature: boolean;
};

export type TechnicianDigestValues = { enabled: boolean; send_at: string };

/** When something of a customer is due for its next service (DES-0028). */
export type ServiceReminder = {
    id: number;
    contact: { id: number; name: string };
    /** Null when nobody wrote down what the job was done on. */
    vehicle: string | null;
    dueOn: string;
    isOverdue: boolean;
    servicedOn: string | null;
    status: 'open' | 'done' | 'dismissed';
    remindedAt: string | null;
    callPlannedAt: string | null;
    /** The next job, when one is booked already. */
    booking: { id: number; time: string; canView: boolean } | null;
    canUpdate: boolean;
};

export type ServiceRemindersPageProps = {
    show: 'due' | 'later' | 'closed';
    dueWithinDays: number;
    reminders: CursorPaginated<ServiceReminder>;
};

export type ServiceRemindersValues = {
    enabled: boolean;
    months: number;
    vehicle_field: string | null;
    email_days_before: number;
    call_days_after: number;
    send_at: string;
};
