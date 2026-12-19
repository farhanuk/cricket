import { Head, Link } from '@inertiajs/react';
import {
    MatchScorecardContent,
    type ScorecardFixture,
    type ScorecardInnings,
    type ScorecardResult,
} from '@/components/match-scorecard-content';

type PageProps = {
    fixture: ScorecardFixture;
    innings: ScorecardInnings[];
    result: ScorecardResult | null;
    matchComplete: boolean;
    backUrl: string;
};

export default function PublicScorecard({
    fixture,
    innings,
    result,
    matchComplete,
    backUrl,
}: PageProps) {
    return (
        <>
            <Head title={`Scorecard · ${fixture.match_label}`} />

            <MatchScorecardContent
                className="public-scorecard"
                fixture={fixture}
                innings={innings}
                result={result}
                matchComplete={matchComplete}
            />

            <p className="mt-8">
                <Link href={backUrl} className="public-show-all">
                    ← Back to stats
                </Link>
            </p>
        </>
    );
}
