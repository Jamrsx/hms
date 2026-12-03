export type Role = 'front_office' | 'supervisor' | 'housekeeper';

export type RoomStatus =
    | 'occupied'
    | 'dirty'
    | 'assigned'
    | 'cleaning'
    | 'inspection'
    | 'ready'
    | 'out_of_order';

export type FobEdge = 'solid' | 'dashed' | 'dotted' | 'double' | 'hatched';

export type RoomStatusMeta = {
    label: string;
    /** CSS colour (a Key Rack token) for the fob body or outline. */
    tone: string;
    /** Second, non-colour cue for the state. */
    edge: FobEdge;
};

export type RoomCard = {
    id: number;
    number: string;
    category: string | null;
    status: RoomStatus;
    isUrgent: boolean;
    urgentNote: string | null;
    urgentUntil: string | null;
    housekeeper: string | null;
    etaAt: string | null;
    /** Null only for a room nobody has touched since it was set up. */
    lastChange: { by: string; at: string } | null;
    hasOpenProblem: boolean;
};

export type BoardFloor = { id: number; name: string; rooms: RoomCard[] };

export type CleaningTaskType = 'checkout' | 'stay_over';

export type OpenTask = {
    id: number;
    type: CleaningTaskType;
    status: 'assigned' | 'cleaning' | 'inspection';
    housekeeper: { id: number; name: string };
    assignedAt: string;
    startedAt: string | null;
    etaAt: string | null;
    finishedAt: string | null;
    sendBackNote: string | null;
};

export type RoomProblem = {
    id: number;
    description: string;
    reportedBy: string;
    onBehalfOf: string | null;
    createdAt: string;
    photos: { id: number; url: string; name: string }[];
};

export type RoomRequest = {
    id: number;
    message: string;
    from: string;
    onBehalfOf: string | null;
    toSide: 'front_office' | 'housekeeping';
    status: 'open' | 'confirmed';
    createdAt: string;
};

export type RoomRecord = {
    id: number;
    event: string;
    from: RoomStatus | null;
    to: RoomStatus | null;
    by: string;
    onBehalfOf: string | null;
    subject: string | null;
    note: string | null;
    at: string;
};

export type RoomAbilities = {
    edit: boolean;
    occupy: boolean;
    checkOut: boolean;
    urgent: boolean;
    outOfOrder: boolean;
    clearOutOfOrder: boolean;
    assign: boolean;
    unassign: boolean;
    approve: boolean;
    sendBack: boolean;
    onBehalf: boolean;
    reportProblem: boolean;
};

export type RoomDetail = RoomCard & {
    floor: string;
    /** Front Office only; null for everyone else. */
    notes: string | null;
    openTask: OpenTask | null;
    openProblems: RoomProblem[];
    openRequests: RoomRequest[];
    records: RoomRecord[];
    can: RoomAbilities;
};

export type HousekeeperOption = { id: number; name: string };

/** A room waiting for inspection, with the task to approve or send back. */
export type ReviewPhoto = { id: number; url: string };

export type InspectionRoom = RoomCard & {
    taskId: number;
    taskType: CleaningTaskType;
    review: {
        startedAt: string | null;
        finishedAt: string | null;
        etaAt: string | null;
        workedMinutes: number;
        lateMinutes: number;
        sentBackBefore: boolean;
        areas: { area: string; before: ReviewPhoto[]; after: ReviewPhoto[] }[];
    };
};

/** A housekeeper's row on the Housekeeping and Team screens. */
export type WorkerRow = {
    id: number;
    name: string;
    supervisor: string | null;
    onShift: boolean;
    /** Null while off shift. */
    since: string | null;
    currentRoom: {
        id: number;
        number: string;
        startedAt: string | null;
        etaAt: string | null;
    } | null;
    lastRoom: { number: string; at: string } | null;
    queue: string[];
    doneToday: number;
};

/** Per-housekeeper history over the last 7 days, oldest day first. */
export type HousekeeperHistory = {
    roomsPerDay: { date: string; count: number }[];
    avgMinutes: number | null;
    sendBacks: number;
};
