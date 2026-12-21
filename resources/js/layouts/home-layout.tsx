import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import PublicLayout from '@/layouts/public-layout';

type SharedAuth = {
    user?: { id: number } | null;
};

export default function HomeLayout({ children }: { children: ReactNode }) {
    const { auth } = usePage<{ auth: SharedAuth }>().props;

    if (auth?.user) {
        return <AppLayout>{children}</AppLayout>;
    }

    return <PublicLayout>{children}</PublicLayout>;
}
