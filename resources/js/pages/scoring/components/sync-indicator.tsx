import { cn } from '@/lib/utils';
import type { FailedAction } from '../types';

export function SyncIndicator({
    pendingCount,
    isOnline,
    isFlushing,
    failedAction,
    onReview,
}: {
    pendingCount: number;
    isOnline: boolean;
    isFlushing: boolean;
    failedAction: FailedAction | null;
    onReview: () => void;
}) {
    if (failedAction !== null) {
        return (
            <button
                type="button"
                onClick={onReview}
                className="inline-flex items-center gap-1.5 rounded-full border border-red-500/40 bg-red-500/10 px-2.5 py-1 text-xs font-medium text-red-700 dark:text-red-300"
            >
                <span className="size-1.5 shrink-0 rounded-full bg-red-500" />
                Sync error
            </button>
        );
    }

    const inFlight = pendingCount > 0 || isFlushing;
    let label = 'Synced';

    if (!isOnline && pendingCount > 0) {
        label = `Offline (${pendingCount})`;
    } else if (inFlight) {
        label = pendingCount > 0 ? `Saving (${pendingCount})` : 'Saving…';
    }

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium',
                inFlight
                    ? 'border-amber-500/40 bg-amber-500/10 text-amber-900 dark:text-amber-200'
                    : 'border-green-500/40 bg-green-500/10 text-green-800 dark:text-green-200',
            )}
        >
            <span
                className={cn(
                    'size-1.5 shrink-0 rounded-full',
                    inFlight ? 'bg-amber-500' : 'bg-green-500',
                )}
            />
            {label}
        </span>
    );
}
