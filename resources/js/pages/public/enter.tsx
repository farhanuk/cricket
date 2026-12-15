import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

export default function PublicEnter() {
    return (
        <>
            <Head title="Enter" />
            <Head>
                <meta
                    head-key="robots"
                    name="robots"
                    content="noindex, nofollow"
                />
            </Head>

            <div className="bg-background flex min-h-svh items-center justify-center px-4">
                <div className="w-full max-w-sm space-y-6 rounded-xl border p-6 shadow-sm">
                    <div className="space-y-1 text-center">
                        <p className="text-2xl font-semibold tracking-tight">
                            Stumped
                        </p>
                        <p className="text-muted-foreground text-sm">
                            Enter the team password to view stats.
                        </p>
                    </div>

                    <Form
                        action="/enter"
                        method="post"
                        className="space-y-4"
                        resetOnSuccess={['password']}
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="password">Password</Label>
                                    <Input
                                        id="password"
                                        type="password"
                                        name="password"
                                        required
                                        autoFocus
                                        autoComplete="current-password"
                                        placeholder="Team password"
                                    />
                                    <InputError message={errors.password} />
                                </div>

                                <Button
                                    type="submit"
                                    className="w-full"
                                    disabled={processing}
                                >
                                    {processing && <Spinner />}
                                    Continue
                                </Button>
                            </>
                        )}
                    </Form>
                </div>
            </div>
        </>
    );
}

PublicEnter.layout = null;
