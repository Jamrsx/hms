export type HmsNotification = {
    id: string;
    data: {
        kind: string;
        title: string;
        body: string;
        room_number: string | null;
        url: string;
    };
    read_at: string | null;
    created_at: string;
};
