import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import SiteHeader from '@/components/site-header';
import '../../css/public.css';

export default function PublicLayout({ children }: { children: ReactNode }) {
    return (
        <div className="public-shell">
            <Head>
                <meta
                    head-key="robots"
                    name="robots"
                    content="noindex, nofollow"
                />
            </Head>

            <SiteHeader variant="public" />

            <main className="public-wrap public-main">{children}</main>

            <footer className="public-footer">
                <div className="public-wrap public-footer__inner">
                    <span>Stumped · cricket app created by Farhan</span>
                </div>
            </footer>
        </div>
    );
}
