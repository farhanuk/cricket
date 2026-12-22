import { Form, Head, Link } from '@inertiajs/react';
import PublicStumpsMark from '@/components/public-stumps-mark';
import { login } from '@/routes';
import '../../../css/public.css';

export default function PublicEnter() {
    return (
        <div className="public-shell public-shell--enter">
            <Head title="Enter" />
            <Head>
                <meta
                    head-key="robots"
                    name="robots"
                    content="noindex, nofollow"
                />
            </Head>

            <div className="public-enter-card">
                <div className="public-enter-card__brand">
                    <div
                        style={{
                            display: 'flex',
                            justifyContent: 'center',
                            marginBottom: 8,
                        }}
                    >
                        <PublicStumpsMark className="public-brand__mark" />
                    </div>
                    <span className="public-brand__wordmark">Stumped</span>
                    <p className="public-enter-card__hint">
                        Enter the password to access the stats.
                    </p>
                </div>

                <Form
                    action="/enter"
                    method="post"
                    resetOnSuccess={['password']}
                >
                    {({ processing, errors }) => (
                        <>
                            <label htmlFor="password">Password</label>
                            <input
                                id="password"
                                type="password"
                                name="password"
                                required
                                autoFocus
                                autoComplete="current-password"
                            />
                            {errors.password ? (
                                <p className="public-enter-error">
                                    {errors.password}
                                </p>
                            ) : null}
                            <button type="submit" disabled={processing}>
                                Continue
                            </button>
                        </>
                    )}
                </Form>

                <p className="public-enter-card__account">
                    Have a full account? <Link href={login()}>Log in here</Link>
                </p>
            </div>
        </div>
    );
}

PublicEnter.layout = null;
