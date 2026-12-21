export function SetupHint({
    setupHint,
    scoringEnabled,
    inputsLocked,
    blockRequiredActive,
}: {
    setupHint: string | null;
    scoringEnabled: boolean;
    inputsLocked: boolean;
    blockRequiredActive: boolean;
}) {
    if (
        setupHint === null ||
        scoringEnabled ||
        inputsLocked ||
        blockRequiredActive
    ) {
        return null;
    }

    return (
        <p className="text-muted-foreground text-center text-sm">{setupHint}</p>
    );
}
