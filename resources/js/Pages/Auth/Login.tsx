import { Head, useForm, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

import Turnstile from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout';
import type { PropsBersama } from '@/types';

interface LoginProps {
    turnstile_site_key: string | null;
    [key: string]: unknown;
}

export default function Login() {
    const { flash, turnstile_site_key } =
        usePage<PropsBersama & LoginProps>().props;
    const form = useForm({
        username: '',
        password: '',
        remember: false,
        'cf-turnstile-response': '',
    });
    // Token Turnstile sekali pakai: widget dipasang ulang setelah
    // kiriman ditolak agar token baru dibuat.
    const [kunciCaptcha, setKunciCaptcha] = useState(0);
    const galatCaptcha = (
        form.errors as Partial<Record<string, string>>
    )['cf-turnstile-response'];

    function kirim(event: FormEvent) {
        event.preventDefault();
        form.post('/login', {
            onFinish: () => form.reset('password'),
            onError: () => {
                form.setData('cf-turnstile-response', '');
                setKunciCaptcha((nilai) => nilai + 1);
            },
        });
    }

    return (
        <AuthLayout
            judul="Masuk"
            keterangan="Masuk dengan username dan kata sandi akun perangkat desa."
        >
            <Head title="Masuk" />

            {flash.status && (
                <p
                    role="status"
                    className="mb-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    {flash.status}
                </p>
            )}

            <form onSubmit={kirim} className="flex flex-col gap-4" noValidate>
                <div className="flex flex-col gap-2">
                    <Label htmlFor="username">Username</Label>
                    <Input
                        id="username"
                        name="username"
                        autoComplete="username"
                        autoFocus
                        value={form.data.username}
                        onChange={(e) =>
                            form.setData('username', e.target.value)
                        }
                        aria-invalid={Boolean(form.errors.username)}
                        aria-describedby={
                            form.errors.username ? 'galat-username' : undefined
                        }
                    />
                    {form.errors.username && (
                        <p
                            id="galat-username"
                            role="alert"
                            className="text-sm text-destructive"
                        >
                            {form.errors.username}
                        </p>
                    )}
                </div>

                <div className="flex flex-col gap-2">
                    <Label htmlFor="password">Kata sandi</Label>
                    <Input
                        id="password"
                        name="password"
                        type="password"
                        autoComplete="current-password"
                        value={form.data.password}
                        onChange={(e) =>
                            form.setData('password', e.target.value)
                        }
                        aria-invalid={Boolean(form.errors.password)}
                        aria-describedby={
                            form.errors.password ? 'galat-password' : undefined
                        }
                    />
                    {form.errors.password && (
                        <p
                            id="galat-password"
                            role="alert"
                            className="text-sm text-destructive"
                        >
                            {form.errors.password}
                        </p>
                    )}
                </div>

                {turnstile_site_key && (
                    <div className="flex flex-col gap-2">
                        <Turnstile
                            key={kunciCaptcha}
                            siteKey={turnstile_site_key}
                            aksi="login"
                            onToken={(token) =>
                                form.setData('cf-turnstile-response', token)
                            }
                        />
                        {galatCaptcha && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {galatCaptcha}
                            </p>
                        )}
                    </div>
                )}

                <label className="flex min-h-11 items-center gap-3 text-sm">
                    <input
                        type="checkbox"
                        className="size-5 accent-primary"
                        checked={form.data.remember}
                        onChange={(e) =>
                            form.setData('remember', e.target.checked)
                        }
                    />
                    Ingat saya di perangkat ini
                </label>

                <Button type="submit" size="lg" disabled={form.processing}>
                    {form.processing ? 'Memeriksa…' : 'Masuk'}
                </Button>
            </form>
        </AuthLayout>
    );
}
