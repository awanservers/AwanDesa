import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';

export default function KonfirmasiKataSandi() {
    const form = useForm({ password: '' });

    function kirim(event: FormEvent) {
        event.preventDefault();
        form.post('/admin/konfirmasi-kata-sandi', {
            onFinish: () => form.reset('password'),
        });
    }

    return (
        <AdminLayout judul="Konfirmasi Kata Sandi">
            <Head title="Konfirmasi Kata Sandi" />
            <h1 className="text-2xl font-bold tracking-tight">
                Konfirmasi Kata Sandi
            </h1>
            <p className="mt-2 max-w-xl leading-relaxed text-muted-foreground">
                Aksi yang Anda tuju bersifat sensitif. Masukkan kata sandi
                akun Anda untuk melanjutkan.
            </p>
            <form onSubmit={kirim} className="mt-6 grid max-w-md gap-4" noValidate>
                <div>
                    <Label htmlFor="password">Kata sandi</Label>
                    <Input
                        id="password"
                        type="password"
                        autoComplete="current-password"
                        autoFocus
                        value={form.data.password}
                        onChange={(e) =>
                            form.setData('password', e.target.value)
                        }
                        aria-invalid={Boolean(form.errors.password)}
                    />
                    {form.errors.password && (
                        <p role="alert" className="mt-1 text-sm text-destructive">
                            {form.errors.password}
                        </p>
                    )}
                </div>
                <div>
                    <Button type="submit" disabled={form.processing}>
                        Konfirmasi
                    </Button>
                </div>
            </form>
        </AdminLayout>
    );
}
