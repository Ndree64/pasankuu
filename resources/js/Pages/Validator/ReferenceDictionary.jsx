import React, { useEffect, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { Search, CheckCircle2, AlertTriangle } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';

const STATUS_CHIPS = [
    { key: 'all', label: 'Semua Status' },
    { key: 'pending_review', label: 'Menunggu Tinjauan' },
    { key: 'approved', label: 'Disetujui' },
    { key: 'changes_requested', label: 'Perlu Revisi' },
    { key: 'draft', label: 'Draf' },
];

export default function ReferenceDictionary({ vocabularies, filters }) {
    const [q, setQ] = useState(filters.q || '');

    useEffect(() => {
        const timer = setTimeout(() => {
            if (q !== (filters.q || '')) {
                router.get('/validator/kamus', { q, status: filters.status }, { preserveState: true, replace: true });
            }
        }, 300);

        return () => clearTimeout(timer);
    }, [q]);

    const decide = (action, id) =>
        router.post(`/validator/kamus/${id}/${action}`, {}, { preserveScroll: true });

    return (
        <AppLayout>
            <Head title="Kamus Referensi Validator" />

            <div className="space-y-6">
                <div>
                    <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                        Kamus Referensi Validator
                    </h1>
                    <p className="text-sm text-ink-soft mt-1">
                        Periksa entri kamus yang diajukan Admin. Entri yang disetujui langsung tampil di kamus Pelajar.
                    </p>
                </div>

                <div className="space-y-3">
                    <div className="relative">
                        <Search className="w-5 h-5 text-ink-soft absolute left-3.5 top-1/2 -translate-y-1/2" aria-hidden="true" />
                        <label htmlFor="val_dict_search" className="sr-only">
                            Cari kata Bahasa Pasan atau arti Indonesia
                        </label>
                        <input
                            id="val_dict_search"
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Cari kata Bahasa Pasan atau arti..."
                            className="w-full h-12 pl-11 pr-4 rounded-[12px] border border-border-control bg-surface text-[15px]"
                        />
                    </div>

                    <div className="flex flex-wrap gap-2">
                        {STATUS_CHIPS.map((chip) => (
                            <button
                                key={chip.key}
                                type="button"
                                onClick={() =>
                                    router.get(
                                        '/validator/kamus',
                                        { q, status: chip.key },
                                        { preserveState: true, replace: true }
                                    )
                                }
                                className={`min-h-11 px-4 rounded-[10px] text-sm font-bold border ${filters.status === chip.key
                                    ? 'bg-brand text-white border-brand-lip'
                                    : 'bg-surface text-ink-soft border-border-control hover:bg-surface-soft'
                                    }`}
                            >
                                {chip.label}
                            </button>
                        ))}
                    </div>
                </div>

                {vocabularies.length === 0 ? (
                    <EmptyState
                        title="Belum ada entri kamus"
                        description="Entri akan muncul di sini setelah Admin menambahkan dan mengajukannya."
                    />
                ) : (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                        {vocabularies.map((v) => (
                            <article key={v.id} className="bg-surface border border-border-subtle rounded-[16px] p-4 space-y-3">
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <h2 className="font-bold text-lg text-ink">{v.pasan_word}</h2>
                                        <p className="text-sm font-semibold text-ink-soft">{v.indonesian_meaning}</p>
                                    </div>
                                    <StatusBadge status={v.validation_status} />
                                </div>
                                {v.source_note && <p className="text-xs text-ink-soft">{v.source_note}</p>}
                                {v.validation_status === 'pending_review' && (
                                    <div className="flex flex-wrap gap-2 justify-end">
                                        <TactileButton
                                            variant="neutral"
                                            onClick={() => decide('request-changes', v.id)}
                                            className="min-h-11 px-3 text-xs"
                                        >
                                            <AlertTriangle className="w-3.5 h-3.5 text-brand" aria-hidden="true" />
                                            <span>Minta Revisi</span>
                                        </TactileButton>
                                        <TactileButton
                                            variant="success"
                                            onClick={() => decide('approve', v.id)}
                                            className="min-h-11 px-3 text-xs"
                                        >
                                            <CheckCircle2 className="w-3.5 h-3.5" aria-hidden="true" />
                                            <span>Setujui</span>
                                        </TactileButton>
                                    </div>
                                )}
                            </article>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
