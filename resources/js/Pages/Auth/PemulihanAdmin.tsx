import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout';

export default function PemulihanAdmin() {
    const form = useForm({
        username: '',
        token: '',
        password: '',
        password_confirmation: '',
    });

    function kirim(event: FormEvent) {
        event.preventDefault();
        form.post('/pemulihan-admin', {
            onFinish: () =>
                form.reset('token', 'password', 'password_confirmation'),
        });
    }

    const kolom = [
        {
            id: 'username',
            label: 'Username admin',
            type: 'text',
            autoComplete: 'username',
        },
        {
            id: 'token',
            label: 'Token pemulihan',
            type: 'text',
            autoComplete: 'off',
        },
        {
            id: 'password',
            label: 'Kata sandi baru',
            type: 'password',
            autoComplete: 'new-password',
        },
        {
            id: 'password_confirmation',
            label: 'Ulangi kata sandi baru',
            type: 'password',
            autoComplete: 'new-password',
        },
    ] as const;

    return (
        <AuthLayout
            judul="Pemulihan Admin"
            keterangan="Ganti kata sandi akun admin memakai token pemulihan sekali pakai dari berkas di server."
        >
            <Head title="Pemulihan Admin" />

            <form onSubmit={kirim} className="flex flex-col gap-4" noValidate>
                {kolom.map((item) => (
                    <div key={item.id} className="flex flex-col gap-2">
                        <Label htmlFor={item.id}>{item.label}</Label>
                        <Input
                            id={item.id}
                            name={item.id}
                            type={item.type}
                            autoComplete={item.autoComplete}
                            autoFocus={item.id === 'username'}
                            value={form.data[item.id]}
                            onChange={(e) =>
                                form.setData(item.id, e.target.value)
                            }
                            aria-invalid={Boolean(form.errors[item.id])}
                            aria-describedby={
                                form.errors[item.id]
                                    ? `galat-${item.id}`
                                    : undefined
                            }
                        />
                        {form.errors[item.id] && (
                            <p
                                id={`galat-${item.id}`}
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {form.errors[item.id]}
                            </p>
                        )}
                    </div>
                ))}

                <Button type="submit" size="lg" disabled={form.processing}>
                    {form.processing ? 'Memproses…' : 'Ganti Kata Sandi'}
                </Button>
            </form>
        </AuthLayout>
    );
}
