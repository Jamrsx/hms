import type { CSSProperties } from "react";
import { ROOM_STATUS_META } from "@/lib/hms";
import { cn } from "@/lib/utils";
import type { RoomStatus } from "@/types/hms";

type Props = {
    status: RoomStatus;
    urgent?: boolean;
    /** Hung in a dark rack cubby: larger, with the key-out label lightened for the walnut ground. */
    onRack?: boolean;
    className?: string;
};

/**
 * A key fob carrying a room's state. The text label always renders, and each
 * state also has its own edge, so the state never depends on colour alone.
 */
export function StatusFob({
    status,
    urgent = false,
    onRack = false,
    className,
}: Props) {
    const meta = ROOM_STATUS_META[status];
    const keyOut = status === "occupied";
    const style: CSSProperties = { "--fob-tone": meta.tone } as CSSProperties;

    return (
        <span
            className={cn("inline-flex items-center gap-1.5", className)}
            data-status={status}
        >
            <span
                style={style}
                className={cn(
                    "inline-flex min-w-16 items-center justify-center rounded-t-md rounded-b-2xl px-2.5 text-[11px] leading-none font-bold tracking-[0.05em] whitespace-nowrap uppercase",
                    onRack ? "h-9 min-w-[4.5rem]" : "h-7",
                    keyOut
                        ? cn(
                              "border-2 border-dashed border-(--fob-tone) bg-transparent",
                              onRack
                                  ? "text-hms-shell-muted"
                                  : "text-muted-foreground",
                          )
                        : "bg-(--fob-tone) text-white",
                    status === "cleaning" && "text-hms-walnut",
                    meta.edge === "dotted" &&
                        "outline-2 outline-offset-2 outline-(--fob-tone) outline-dotted",
                    meta.edge === "double" &&
                        "outline-[3px] outline-offset-1 outline-(--fob-tone) outline-double",
                    meta.edge === "hatched" && "hms-hatched",
                )}
            >
                {status === "cleaning" && <Broom large={onRack} />}
                {meta.label}
            </span>
            {urgent && (
                <span className="inline-flex h-5 items-center rounded-sm bg-hms-urgent px-1.5 text-[10px] leading-none font-bold tracking-[0.06em] text-white uppercase">
                    Urgent
                </span>
            )}
        </span>
    );
}

/**
 * A small sweeping broom with dust, so a room being cleaned is easy to spot. It stands still
 * when the user's system asks for reduced motion.
 */
function Broom({ large }: { large: boolean }) {
    return (
        <span
            aria-hidden="true"
            className={cn(
                "relative -ml-0.5 mr-1 inline-block",
                large ? "size-5" : "size-4",
            )}
        >
            <svg
                viewBox="0 0 24 24"
                className="hms-broom absolute inset-0 size-full"
                fill="none"
                stroke="currentColor"
                strokeLinecap="round"
                strokeLinejoin="round"
            >
                <path d="M19 2 11.5 12.5" strokeWidth="2.2" />
                <path
                    d="M8.6 11.2 13.6 14.8 11.4 21.5 3.5 15.8Z"
                    fill="currentColor"
                    fillOpacity="0.25"
                    strokeWidth="1.8"
                />
                <path
                    d="M7.4 16.6 6 18.6M9.6 18.2 8.4 20.3"
                    strokeWidth="1.4"
                />
            </svg>
            <span className="hms-dust absolute -bottom-0.5 -left-1 size-1 rounded-full bg-current" />
            <span className="hms-dust hms-dust-late absolute -bottom-0.5 left-0 size-[3px] rounded-full bg-current" />
        </span>
    );
}
