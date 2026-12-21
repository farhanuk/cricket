import type { ScoringState } from '../types';

export function InningsCompleteBanner({
    state,
    canReopenInnings,
    submitting,
    onReopen,
}: {
    state: ScoringState;
    canReopenInnings: boolean;
    submitting: boolean;
    onReopen: () => void;
}) {
    if (!state.is_complete) {
        return null;
    }

    return (
        <div className="mx-4 mt-4 space-y-3">
            <div className="rounded-xl border border-green-500/30 bg-green-500/10 px-4 py-3 text-center">
                <p className="font-semibold text-green-700 dark:text-green-300">
                    Innings complete
                </p>
                <p className="text-sm">
                    Final score: {state.total_runs}/{state.wickets}
                </p>
                {canReopenInnings && (
                    <button
                        type="button"
                        disabled={submitting}
                        onClick={onReopen}
                        className="text-primary mt-2 text-sm underline underline-offset-4 disabled:opacity-50"
                    >
                        Reopen innings
                    </button>
                )}
            </div>
            {!canReopenInnings && (
                <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-center">
                    <p className="font-semibold text-amber-800 dark:text-amber-200">
                        Match locked — only an admin can reopen
                    </p>
                    <p className="text-muted-foreground mt-1 text-sm">
                        You can view the scorecard and figures, but scoring is
                        read-only.
                    </p>
                </div>
            )}
        </div>
    );
}
