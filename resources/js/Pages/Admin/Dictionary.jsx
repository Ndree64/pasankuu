import React, { useEffect, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Plus, Search, Send, RotateCcw, Trash2, Pencil, AlertCircle } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';

function EntryForm({ initial = null, onDone, onCancel = null }) {
    const form = useForm({
        pasan_word: initial?.pasan_word ?? '',
        indonesian_meaning: initial?.indonesian_meaning ?? '',
        source_note: initial?.source_note ?? '',
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                if (!initial) form.reset();
                onDone();
            },
        };
        if (initial) {
            form.put(`/admin/kamus/${initial.id}`, options);
        } else {
            form.post('/admin/kamus', options);
        }
    };

    const field = (name, label, placeholder, required = true) => (
        <div>
            <label htmlFor={`${initial?.id ?? 'new'}_${name}`} className="block text-sm font-semibold text-ink mb-1">
                {label}
            </label>
            <input
                id={`${initial?.id ?? 'new'}_${name}`}
                type="text"
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
                placeholder={placeholder}
                required={required}
                className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
            />
            {form.errors[name] && (
                <p className="mt-1 text-xs text-brand flex items-center gap-1">
                    <AlertCircle className="w-4 h-4" aria-hidden="true" />
                    <span>{form.errors[name]}</span>
                </p>
            )}
        </div>
    );

    return (
        <form onSubmit={handleSubmit} className="space-y-3 bg-surface-soft border border-border-subtle rounded-[16px] p-4">
            <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                {field('pasan_word', 'Kata Bahasa Pasan', 'Contoh: Tabea')}
                {field('indonesian_meaning', 'Arti Bahasa Indonesia', 'Contoh: Salam hormat')}
                {field('source_note', 'Catatan Sumber (opsional)', 'Penutur atau asal data', false)}
            </div>
            <div className="flex flex-wrap gap-2 justify-end">
                {onCancel && (
                    <TactileButton variant="neutral" onClick={onCancel}>
                        Batal
                    </TactileButton>
                )}
                <TactileButton type="submit" variant="brand" disabled={form.processing}>
                    {form.processing ? 'Menyimpan...' : initial ? 'Simpan Perubahan' : 'Simpan Entri'}
                </TactileButton>
            </div>
        </form>
    );
}

function EntryRow({ entry }) {
    const [editing, setEditing] = useState(false);
    const locked = entry.validation_status === 'pending_review';
    const canSubmit = entry.validation_status === 'draft' || entry.validation_status === 'changes_requested';

    const act = (method, url) => router[method](url, {}, { preserveScroll: true });

    const handleDelete = () => {
        if (window.confirm(`Hapus entri "${entry.pasan_word}" dari kamus?`)) {
            act('delete', `/admin/kamus/${entry.id}`);
        }
    };

    return (
        <div className="p-4 space-y-3">
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div className="space-y-0.5 min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-bold text-lg text-ink">{entry.pasan_word}</span>
                        <StatusBadge status={entry.validation_status} />
                    </div>
                    <p className="text-sm font-semibold text-ink-soft">{entry.indonesian_meaning}</p>
                    {entry.source_note && <p className="text-xs text-ink-soft">{entry.source_note}</p>}
                </div>

                <div className="flex flex-wrap items-center gap-2 shrink-0">
                    <button
                        type="button"
                        disabled={locked}
                        onClick={() => setEditing((prev) => !prev)}
                        className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold text-ink disabled:opacity-40"
                    >
                        <Pencil className="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Ubah</span>
                    </button>
                    {canSubmit && (
                        <TactileButton
                            variant="accent"
                            onClick={() => act('post', `/admin/kamus/${entry.id}/submit-review`)}
                            className="min-h-11 px-3 text-xs"
                        >
                            <Send className="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Ajukan Validasi</span>
                        </TactileButton>
                    )}
                    {locked && (
                        <TactileButton
                            variant="neutral"
                            onClick={() => act('post', `/admin/kamus/${entry.id}/cancel-review`)}
                            className="min-h-11 px-3 text-xs"
                        >
                            <RotateCcw className="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Batalkan Pengajuan</span>
                        </TactileButton>
                    )}
                    <button
                        type="button"
                        disabled={locked}
                        onClick={handleDelete}
                        aria-label={`Hapus ${entry.pasan_word}`}
                        className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] bg-brand-tint text-brand text-xs font-bold disabled:opacity-40"
                    >
                        <Trash2 className="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Hapus</span>
                    </button>
                </div>
            </div>

            {editing && (
                <EntryForm initial={entry} onDone={() => setEditing(false)} onCancel={() => setEditing(false)} />
            )}
        </div>
    );
}

export default function Dictionary({ vocabularies, filters }) {
    const { errors } = usePage().props;
    const [q, setQ] = useState(filters.q || '');
    const [showAdd, setShowAdd] = useState(false);

    useEffect(() => {
        const timer = setTimeout(() => {
            if (q !== (filters.q || '')) {
                router.get('/admin/kamus', { q }, { preserveState: true, replace: true });
            }
        }, 300);

        return () => clearTimeout(timer);
    }, [q]);

    const groups = vocabularies.reduce((acc, entry) => {
        const letter = entry.pasan_word.charAt(0).toUpperCase();
        (acc[letter] ||= []).push(entry);
        return acc;
    }, {});

    return (
        <AppLayout>
            <Head title="Kelola Kamus" />

            <div className="space-y-6">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">Kelola Kamus</h1>
                        <p className="text-sm text-ink-soft mt-1">
                            Entri kamus diinput langsung oleh Admin, lalu diperiksa Validator sebelum tampil bagi Pelajar. Kosakata pada materi pelajaran tidak otomatis masuk kamus.
                        </p>
                    </div>
                    <TactileButton variant="brand" onClick={() => setShowAdd((prev) => !prev)}>
                        <Plus className="w-4 h-4" aria-hidden="true" />
                        <span>Tambah Entri</span>
                    </TactileButton>
                </div>

                {errors.status && (
                    <div role="alert" className="p-4 rounded-[16px] bg-brand-tint border border-brand text-sm font-semibold text-brand flex items-center gap-2.5">
                        <AlertCircle className="w-5 h-5 shrink-0" aria-hidden="true" />
                        <span>{errors.status}</span>
                    </div>
                )}

                {showAdd && <EntryForm onDone={() => setShowAdd(false)} onCancel={() => setShowAdd(false)} />}

                <div className="relative">
                    <Search className="w-5 h-5 text-ink-soft absolute left-3.5 top-1/2 -translate-y-1/2" aria-hidden="true" />
                    <label htmlFor="admin_dict_search" className="sr-only">
                        Cari kata Bahasa Pasan atau arti Indonesia
                    </label>
                    <input
                        id="admin_dict_search"
                        type="search"
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        placeholder="Cari kata Bahasa Pasan atau arti..."
                        className="w-full h-12 pl-11 pr-4 rounded-[12px] border border-border-control bg-surface text-[15px]"
                    />
                </div>

                {vocabularies.length === 0 ? (
                    <EmptyState
                        title="Belum ada entri kamus"
                        description="Klik Tambah Entri untuk menambahkan kata Bahasa Pasan beserta artinya."
                    />
                ) : (
                    <div className="space-y-5">
                        {Object.entries(groups).map(([letter, entries]) => (
                            <section key={letter} className="space-y-2">
                                <h2 className="font-display text-lg font-bold text-brand">{letter}</h2>
                                <div className="bg-surface border border-border-subtle rounded-[16px] divide-y divide-border-subtle">
                                    {entries.map((entry) => (
                                        <EntryRow key={entry.id} entry={entry} />
                                    ))}
                                </div>
                            </section>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
