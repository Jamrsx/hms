/** The brass number plate a room carries on the key rack. */
export function RoomPlate({ number }: { number: string }) {
    return (
        <span className="inline-flex min-w-14 justify-center rounded-[3px] bg-hms-brass px-2.5 py-1 font-display text-xl leading-none font-extrabold text-hms-plate-ink tabular-nums">
            {number}
        </span>
    );
}
