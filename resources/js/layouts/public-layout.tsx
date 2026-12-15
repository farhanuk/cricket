import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type SeasonOption = {
    id: number;
    name: string;
};

type PublicPageProps = {
    name?: string;
    auth?: {
        user?: unknown;
        can_manage?: boolean;
    };
    seasons?: SeasonOption[];
    selectedSeasonId?: number | null;
};

export default function PublicLayout({ children }: { children: ReactNode }) {
    const { name, auth, seasons, selectedSeasonId } =
        usePage<PublicPageProps>().props;
    const canManage = Boolean(auth?.can_manage);
    const showSeasonFilter = Array.isArray(seasons);
    const seasonValue =
        selectedSeasonId === null || selectedSeasonId === undefined
            ? 'all'
            : String(selectedSeasonId);

    return (
        <div className="bg-background min-h-svh">
            <Head>
                <meta
                    head-key="robots"
                    name="robots"
                    content="noindex, nofollow"
                />
            </Head>
            <header className="border-b">
                <div className="mx-auto flex max-w-5xl flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-center justify-between gap-4">
                        <Link
                            href="/"
                            className="text-lg font-semibold tracking-tight"
                        >
                            {name ?? 'Stumped'}
                        </Link>
                        {canManage && (
                            <Link
                                href="/dashboard"
                                className="text-muted-foreground hover:text-foreground text-sm underline-offset-4 hover:underline sm:hidden"
                            >
                                Dashboard
                            </Link>
                        )}
                    </div>
                    <div className="flex items-center gap-3">
                        {showSeasonFilter && (
                            <Select
                                value={seasonValue}
                                onValueChange={(value) => {
                                    router.get(
                                        '/',
                                        value === 'all'
                                            ? { season: 'all' }
                                            : { season: value },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                            replace: true,
                                        },
                                    );
                                }}
                            >
                                <SelectTrigger className="w-full sm:w-[220px]">
                                    <SelectValue placeholder="Season" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All seasons
                                    </SelectItem>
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
                        )}
                        {canManage && (
                            <Link
                                href="/dashboard"
                                className="text-muted-foreground hover:text-foreground hidden text-sm underline-offset-4 hover:underline sm:inline"
                            >
                                Dashboard
                            </Link>
                        )}
                    </div>
                </div>
            </header>
            <main className="mx-auto max-w-5xl px-4 py-6">{children}</main>
        </div>
    );
}
