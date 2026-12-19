import { Head, Link } from '@inertiajs/react';
import MatchHomeButton from '@/components/match-home-button';
import {
    MatchScorecardContent,
    type ScorecardFixture,
    type ScorecardInnings,
    type ScorecardResult,
} from '@/components/match-scorecard-content';
import { Button } from '@/components/ui/button';

type PageProps = {
    fixture: ScorecardFixture;
    innings: ScorecardInnings[];
    result: ScorecardResult | null;
    matchComplete: boolean;
};

export default function MatchScorecard({
    fixture,
    innings,
    result,
    matchComplete,
}: PageProps) {
    return (
        <>
            <Head title={`Scorecard · ${fixture.match_label}`} />

            <MatchHomeButton fixtureId={fixture.id} />

            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <MatchScorecardContent
                    fixture={fixture}
                    innings={innings}
                    result={result}
                    matchComplete={matchComplete}
                />

                <Button variant="outline" asChild>
                    <Link href={`/fixtures/${fixture.id}/match`}>
                        Back to match
                    </Link>
                </Button>
            </div>
        </>
    );
}

MatchScorecard.layout = {
    breadcrumbs: [
        {
            title: 'Fixtures',
            href: '/fixtures',
        },
        {
            title: 'Scorecard',
            href: '/fixtures',
        },
    ],
};
