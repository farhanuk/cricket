import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';

type SeasonOption = {
    id: number;
    name: string;
    team_id: number;
};

type TeamOption = {
    id: number;
    name: string;
};

type PageProps = {
    seasons: SeasonOption[];
    teams: TeamOption[];
    defaultSeasonId: number | null;
    defaultHomeTeamId: number | null;
};

export default function FixturesCreate({
    seasons,
    teams,
    defaultSeasonId,
    defaultHomeTeamId,
}: PageProps) {
    const form = useForm({
        season_id: defaultSeasonId ? String(defaultSeasonId) : '',
        home_team_id: defaultHomeTeamId ? String(defaultHomeTeamId) : '',
        away_team_id: '',
        played_at: '',
        venue: '',
        overs: 12,
        balls_per_over: 6,
    });

    const setSeason = (value: string) => {
        form.setData('season_id', value);
        const season = seasons.find((row) => String(row.id) === value);
        if (season) {
            form.setData('home_team_id', String(season.team_id));
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            season_id: data.season_id ? Number(data.season_id) : null,
            home_team_id: data.home_team_id ? Number(data.home_team_id) : null,
            away_team_id: data.away_team_id ? Number(data.away_team_id) : null,
            played_at: data.played_at || null,
            venue: data.venue || null,
        }));

        form.post('/fixtures');
    };

    return (
        <>
            <Head title="New fixture" />

            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Heading title="New fixture" />

                <form onSubmit={submit} className="max-w-xl space-y-6">
                    <div className="grid gap-2">
                        <Label htmlFor="season_id">Season</Label>
                        <Select
                            value={form.data.season_id || undefined}
                            onValueChange={setSeason}
                        >
                            <SelectTrigger id="season_id" className="w-full">
                                <SelectValue placeholder="Select a season" />
                            </SelectTrigger>
                            <SelectContent>
                                {seasons.map((season) => (
                                    <SelectItem
                                        key={season.id}
                                        value={String(season.id)}
                                    >
                                        {season.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.season_id} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="home_team_id">Home team</Label>
                        <Select
                            value={form.data.home_team_id || undefined}
                            onValueChange={(value) =>
                                form.setData('home_team_id', value)
                            }
                        >
                            <SelectTrigger id="home_team_id" className="w-full">
                                <SelectValue placeholder="Select home team" />
                            </SelectTrigger>
                            <SelectContent>
                                {teams.map((team) => (
                                    <SelectItem
                                        key={team.id}
                                        value={String(team.id)}
                                    >
                                        {team.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.home_team_id} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="away_team_id">Away team</Label>
                        <Select
                            value={form.data.away_team_id || undefined}
                            onValueChange={(value) =>
                                form.setData('away_team_id', value)
                            }
                        >
                            <SelectTrigger id="away_team_id" className="w-full">
                                <SelectValue placeholder="TBC (optional)" />
                            </SelectTrigger>
                            <SelectContent>
                                {teams.map((team) => (
                                    <SelectItem
                                        key={team.id}
                                        value={String(team.id)}
                                    >
                                        {team.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <p className="text-muted-foreground text-sm">
                            Leave blank when the away side is unknown. The match
                            label shows TBC and the fixture is excluded from
                            standings until an away team is set.
                        </p>
                        <InputError message={form.errors.away_team_id} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="played_at">Date</Label>
                        <Input
                            id="played_at"
                            type="date"
                            value={form.data.played_at}
                            onChange={(event) =>
                                form.setData('played_at', event.target.value)
                            }
                        />
                        <InputError message={form.errors.played_at} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="venue">Venue</Label>
                        <Input
                            id="venue"
                            value={form.data.venue}
                            onChange={(event) =>
                                form.setData('venue', event.target.value)
                            }
                            placeholder="Venue name"
                        />
                        <InputError message={form.errors.venue} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="overs">Overs</Label>
                        <Input
                            id="overs"
                            type="number"
                            min={1}
                            max={50}
                            value={form.data.overs}
                            onChange={(event) =>
                                form.setData(
                                    'overs',
                                    Number(event.target.value),
                                )
                            }
                            required
                        />
                        <InputError message={form.errors.overs} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="balls_per_over">Balls per over</Label>
                        <Input
                            id="balls_per_over"
                            type="number"
                            min={1}
                            max={12}
                            value={form.data.balls_per_over}
                            onChange={(event) =>
                                form.setData(
                                    'balls_per_over',
                                    Number(event.target.value),
                                )
                            }
                            required
                        />
                        <InputError message={form.errors.balls_per_over} />
                    </div>

                    <div className="flex items-center gap-4">
                        <Button
                            type="submit"
                            disabled={form.processing || seasons.length === 0}
                        >
                            {form.processing && <Spinner />}
                            Create fixture
                        </Button>
                        <TextLink href="/fixtures">Cancel</TextLink>
                    </div>
                </form>
            </div>
        </>
    );
}

FixturesCreate.layout = {
    breadcrumbs: [
        {
            title: 'Fixtures',
            href: '/fixtures',
        },
        {
            title: 'New fixture',
            href: '/fixtures/create',
        },
    ],
};
