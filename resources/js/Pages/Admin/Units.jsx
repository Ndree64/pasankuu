import React, { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Plus,
    Send,
    Globe,
    Pencil,
    AlertCircle,
    Trophy,
    ChevronDown,
    ChevronUp,
    Trash2,
} from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';

export default function Units({ units }) {
    const { errors } = usePage().props;
    const [showNewUnitForm, setShowNewUnitForm] = useState(false);
    const [activeUnitId, setActiveUnitId] = useState(null);
    const [editingUnitId, setEditingUnitId] = useState(null);
    const [expandedIds, setExpandedIds] = useState(() => (units[0]?.id ? [units[0].id] : []));

    const newUnitForm = useForm({
        title: '',
        description: '',
    });

    const editUnitForm = useForm({
        title: '',
        description: '',
    });

    const newLessonForm = useForm({
        title: '',
        description: '',
        objective: '',
    });

    const toggleExpand = (unitId) => {
        setExpandedIds((prev) =>
            prev.includes(unitId) ? prev.filter((id) => id !== unitId) : [...prev, unitId]
        );
    };

    const handleCreateUnit = (e) => {
        e.preventDefault();
        newUnitForm.post('/admin/units', {
            preserveScroll: true,
            onSuccess: () => {
                newUnitForm.reset();
                setShowNewUnitForm(false);
            },
        });
    };

    const startEditUnit = (unit) => {
        if (editingUnitId === unit.id) {
            setEditingUnitId(null);
            return;
        }
        setActiveUnitId(null);
        editUnitForm.clearErrors();
        editUnitForm.setData({
            title: unit.title,
            description: unit.description || '',
        });
        setEditingUnitId(unit.id);
    };

    const handleUpdateUnit = (e, unitId) => {
        e.preventDefault();
        editUnitForm.put(`/admin/units/${unitId}`, {
            preserveScroll: true,
            onSuccess: () => setEditingUnitId(null),
        });
    };

    const handleCreateLesson = (e, unitId) => {
        e.preventDefault();
        newLessonForm.post(`/admin/units/${unitId}/lessons`, {
            onSuccess: () => {
                newLessonForm.reset();
                setActiveUnitId(null);
            },
        });
    };

    const handleDeleteUnit = (unit) => {
        if (!window.confirm(`Hapus Bagian ${unit.order_number}: "${unit.title}" beserta seluruh pelajaran dan kuis di dalamnya?`)) {
            return;
        }
        router.delete(`/admin/units/${unit.id}`, { preserveScroll: true });
    };

    const handleDeleteLesson = (unitOrder, lesson) => {
        if (!window.confirm(`Hapus Pelajaran ${unitOrder}.${lesson.order_number}: "${lesson.title}"?`)) {
            return;
        }
        router.delete(`/admin/lessons/${lesson.id}`, { preserveScroll: true });
    };

    return (
        <AppLayout>
            <Head title="Kurikulum & Bagian" />

            <div className="space-y-6">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                            Kurikulum & Bagian
                        </h1>
                        <p className="text-sm text-ink-soft mt-1">
                            Kelola seluruh bagian, pelajaran, dan kuis bagian dalam satu tampilan ringkas.
                        </p>
                    </div>
                    <TactileButton
                        variant="brand"
                        onClick={() => setShowNewUnitForm((prev) => !prev)}
                    >
                        <Plus className="w-4 h-4" aria-hidden="true" />
                        <span>Tambah Bagian</span>
                    </TactileButton>
                </div>

                {(errors.unit || errors.lesson) && (
                    <div
                        role="alert"
                        className="p-4 rounded-[16px] bg-brand-tint border border-brand text-sm font-semibold text-brand flex items-center gap-2.5"
                    >
                        <AlertCircle className="w-5 h-5 shrink-0" aria-hidden="true" />
                        <span>{errors.unit || errors.lesson}</span>
                    </div>
                )}

                {showNewUnitForm && (
                    <form
                        onSubmit={handleCreateUnit}
                        className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 space-y-4"
                    >
                        <h2 className="font-display text-lg font-bold text-ink">Tambah Bagian Baru</h2>
                        <div className="space-y-3">
                            <div>
                                <label htmlFor="new_unit_title" className="block text-sm font-semibold text-ink mb-1">
                                    Judul Bagian
                                </label>
                                <input
                                    id="new_unit_title"
                                    type="text"
                                    value={newUnitForm.data.title}
                                    onChange={(e) => newUnitForm.setData('title', e.target.value)}
                                    placeholder="Contoh: Kegiatan di Pasar"
                                    className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                                    required
                                />
                                {newUnitForm.errors.title && (
                                    <p className="mt-1 text-xs text-brand flex items-center gap-1">
                                        <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                        <span>{newUnitForm.errors.title}</span>
                                    </p>
                                )}
                            </div>
                            <div>
                                <label htmlFor="new_unit_desc" className="block text-sm font-semibold text-ink mb-1">
                                    Deskripsi Singkat (opsional)
                                </label>
                                <textarea
                                    id="new_unit_desc"
                                    rows={2}
                                    value={newUnitForm.data.description}
                                    onChange={(e) => newUnitForm.setData('description', e.target.value)}
                                    placeholder="Gambaran materi yang dipelajari pada bagian ini"
                                    className="w-full p-3 rounded-[12px] border border-border-control bg-surface text-sm"
                                />
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2 justify-end">
                            <TactileButton
                                variant="neutral"
                                onClick={() => {
                                    newUnitForm.reset();
                                    setShowNewUnitForm(false);
                                }}
                            >
                                Batal
                            </TactileButton>
                            <TactileButton type="submit" variant="brand" disabled={newUnitForm.processing}>
                                {newUnitForm.processing ? 'Menyimpan...' : 'Simpan Bagian'}
                            </TactileButton>
                        </div>
                    </form>
                )}

                <div className="space-y-4">
                    {units.map((unit) => {
                        const publishedCount = unit.lessons.filter((l) => l.status === 'published').length;
                        const isExpanded = expandedIds.includes(unit.id);
                        const quizQuestionsCount = unit.quiz?.questions_count ?? 0;
                        const hasPendingReview = unit.lessons.some((l) => l.status === 'pending_review')
                            || unit.quiz?.status === 'pending_review';

                        return (
                            <section
                                key={unit.id}
                                className="bg-surface border border-border-subtle rounded-[20px] overflow-hidden"
                            >
                                <button
                                    type="button"
                                    aria-expanded={isExpanded}
                                    onClick={() => toggleExpand(unit.id)}
                                    className="w-full tactile-brand px-5 py-4 flex items-center justify-between gap-3 text-left"
                                >
                                    <div className="min-w-0">
                                        <p className="text-xs font-bold uppercase tracking-wider text-white/90">
                                            BAGIAN {unit.order_number} | {publishedCount} / {unit.lessons.length} Pelajaran Terbit | Kuis: {quizQuestionsCount}/15-20 soal
                                        </p>
                                        <h2 className="font-display text-xl font-bold text-white truncate">
                                            {unit.title}
                                        </h2>
                                    </div>
                                    <span className="inline-flex items-center gap-1.5 min-h-11 px-3 rounded-[12px] bg-white/15 text-white text-xs font-bold shrink-0">
                                        <span>{isExpanded ? 'Tutup' : 'Lihat'}</span>
                                        {isExpanded ? (
                                            <ChevronUp className="w-4 h-4" aria-hidden="true" />
                                        ) : (
                                            <ChevronDown className="w-4 h-4" aria-hidden="true" />
                                        )}
                                    </span>
                                </button>

                                {isExpanded && (
                                    <div>
                                        <div className="px-5 py-3.5 bg-surface-soft border-b border-border-subtle flex flex-wrap items-center justify-between gap-3">
                                            <p className="text-xs sm:text-sm text-ink-soft">
                                                {unit.description || 'Belum ada deskripsi untuk bagian ini.'}
                                            </p>
                                            <div className="flex flex-wrap items-center gap-2 shrink-0">
                                                <button
                                                    type="button"
                                                    onClick={() => startEditUnit(unit)}
                                                    className="inline-flex items-center gap-1.5 min-h-11 px-3.5 rounded-[12px] bg-surface border border-border-control text-ink text-xs font-bold hover:bg-surface-highlight"
                                                >
                                                    <Pencil className="w-4 h-4" aria-hidden="true" />
                                                    <span>Edit Bagian</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setEditingUnitId(null);
                                                        setActiveUnitId(activeUnitId === unit.id ? null : unit.id);
                                                    }}
                                                    className="inline-flex items-center gap-1.5 min-h-11 px-3.5 rounded-[12px] bg-surface border border-border-control text-ink text-xs font-bold hover:bg-surface-highlight"
                                                >
                                                    <Plus className="w-4 h-4" aria-hidden="true" />
                                                    <span>Tambah Pelajaran Draf</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    disabled={units.length <= 1 || hasPendingReview}
                                                    onClick={() => handleDeleteUnit(unit)}
                                                    className="inline-flex items-center gap-1.5 min-h-11 px-3.5 rounded-[12px] bg-brand-tint text-brand text-xs font-bold hover:opacity-90 disabled:opacity-40"
                                                >
                                                    <Trash2 className="w-4 h-4" aria-hidden="true" />
                                                    <span>Hapus Bagian</span>
                                                </button>
                                            </div>
                                        </div>

                                        {editingUnitId === unit.id && (
                                            <form
                                                onSubmit={(e) => handleUpdateUnit(e, unit.id)}
                                                className="p-4 sm:p-5 bg-surface-soft border-b border-border-subtle space-y-3"
                                            >
                                                <h3 className="font-semibold text-sm text-ink">
                                                    Ubah Bagian {unit.order_number}
                                                </h3>
                                                <div>
                                                    <label
                                                        htmlFor={`edit_unit_title_${unit.id}`}
                                                        className="block text-xs font-semibold text-ink mb-1"
                                                    >
                                                        Judul Bagian
                                                    </label>
                                                    <input
                                                        id={`edit_unit_title_${unit.id}`}
                                                        type="text"
                                                        value={editUnitForm.data.title}
                                                        onChange={(e) => editUnitForm.setData('title', e.target.value)}
                                                        placeholder="Judul bagian"
                                                        className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                                                        required
                                                    />
                                                    {editUnitForm.errors.title && (
                                                        <p className="mt-1 text-xs text-brand flex items-center gap-1">
                                                            <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                                            <span>{editUnitForm.errors.title}</span>
                                                        </p>
                                                    )}
                                                </div>
                                                <div>
                                                    <label
                                                        htmlFor={`edit_unit_desc_${unit.id}`}
                                                        className="block text-xs font-semibold text-ink mb-1"
                                                    >
                                                        Deskripsi Singkat (opsional)
                                                    </label>
                                                    <textarea
                                                        id={`edit_unit_desc_${unit.id}`}
                                                        rows={2}
                                                        value={editUnitForm.data.description}
                                                        onChange={(e) => editUnitForm.setData('description', e.target.value)}
                                                        placeholder="Gambaran materi yang dipelajari pada bagian ini"
                                                        className="w-full p-3 rounded-[12px] border border-border-control bg-surface text-sm"
                                                    />
                                                </div>
                                                <div className="flex gap-2 justify-end">
                                                    <TactileButton variant="neutral" onClick={() => setEditingUnitId(null)}>
                                                        Batal
                                                    </TactileButton>
                                                    <TactileButton type="submit" variant="brand" disabled={editUnitForm.processing}>
                                                        {editUnitForm.processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                                                    </TactileButton>
                                                </div>
                                            </form>
                                        )}

                                        {activeUnitId === unit.id && (
                                            <form
                                                onSubmit={(e) => handleCreateLesson(e, unit.id)}
                                                className="p-4 sm:p-5 bg-surface-soft border-b border-border-subtle space-y-3"
                                            >
                                                <h3 className="font-semibold text-sm text-ink">
                                                    Pelajaran Draf Baru di Bagian {unit.order_number}
                                                </h3>
                                                <div>
                                                    <label
                                                        htmlFor={`new_title_${unit.id}`}
                                                        className="block text-xs font-semibold text-ink mb-1"
                                                    >
                                                        Judul Pelajaran
                                                    </label>
                                                    <input
                                                        id={`new_title_${unit.id}`}
                                                        type="text"
                                                        value={newLessonForm.data.title}
                                                        onChange={(e) => newLessonForm.setData('title', e.target.value)}
                                                        placeholder="Judul pelajaran"
                                                        className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                                                        required
                                                    />
                                                    {newLessonForm.errors.title && (
                                                        <p className="mt-1 text-xs text-brand flex items-center gap-1">
                                                            <AlertCircle className="w-4 h-4" aria-hidden="true" />
                                                            <span>{newLessonForm.errors.title}</span>
                                                        </p>
                                                    )}
                                                </div>
                                                <div className="flex gap-2 justify-end">
                                                    <TactileButton variant="neutral" onClick={() => setActiveUnitId(null)}>
                                                        Batal
                                                    </TactileButton>
                                                    <TactileButton type="submit" variant="brand" disabled={newLessonForm.processing}>
                                                        Simpan Draf
                                                    </TactileButton>
                                                </div>
                                            </form>
                                        )}

                                        <div className="divide-y divide-border-subtle">
                                            {unit.lessons.length === 0 ? (
                                                <div className="px-5 py-4 text-sm text-ink-soft">
                                                    Bagian ini belum memiliki pelajaran. Klik Tambah Pelajaran Draf di atas untuk mulai mengisi materi.
                                                </div>
                                            ) : (
                                                unit.lessons.map((lesson) => (
                                                    <div
                                                        key={lesson.id}
                                                        className="px-5 py-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
                                                    >
                                                        <div className="space-y-1">
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <span className="text-xs font-bold text-ink-soft">
                                                                    Pelajaran {unit.order_number}.{lesson.order_number} (v{lesson.content_version})
                                                                </span>
                                                                <StatusBadge status={lesson.status} />
                                                            </div>
                                                            <p className="font-semibold text-ink">{lesson.title}</p>
                                                        </div>

                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <TactileButton
                                                                variant="neutral"
                                                                href={`/admin/lessons/${lesson.id}`}
                                                                className="min-h-11 px-3.5 text-xs"
                                                            >
                                                                <Pencil className="w-3.5 h-3.5" aria-hidden="true" />
                                                                <span>Kelola</span>
                                                            </TactileButton>

                                                            {(lesson.status === 'draft' || lesson.status === 'changes_requested') && (
                                                                <TactileButton
                                                                    variant="accent"
                                                                    onClick={() => router.post(`/admin/lessons/${lesson.id}/submit-review`)}
                                                                    className="min-h-11 px-3.5 text-xs"
                                                                >
                                                                    <Send className="w-3.5 h-3.5" aria-hidden="true" />
                                                                    <span>Ajukan Validasi</span>
                                                                </TactileButton>
                                                            )}

                                                            {lesson.status === 'approved' && (
                                                                <TactileButton
                                                                    variant="success"
                                                                    onClick={() => router.post(`/admin/lessons/${lesson.id}/publish`)}
                                                                    className="min-h-11 px-3.5 text-xs"
                                                                >
                                                                    <Globe className="w-3.5 h-3.5" aria-hidden="true" />
                                                                    <span>Terbitkan</span>
                                                                </TactileButton>
                                                            )}

                                                            <button
                                                                type="button"
                                                                disabled={lesson.status === 'pending_review'}
                                                                onClick={() => handleDeleteLesson(unit.order_number, lesson)}
                                                                aria-label={`Hapus ${lesson.title}`}
                                                                className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] bg-brand-tint text-brand text-xs font-bold hover:opacity-90 disabled:opacity-40"
                                                            >
                                                                <Trash2 className="w-3.5 h-3.5" aria-hidden="true" />
                                                                <span>Hapus</span>
                                                            </button>
                                                        </div>
                                                    </div>
                                                ))
                                            )}

                                            {unit.quiz && (
                                                <div className="px-5 py-3.5 bg-surface-soft flex flex-wrap items-center justify-between gap-3">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <Trophy className="w-4 h-4 text-accent-lip" aria-hidden="true" />
                                                        <span className="text-sm font-bold text-ink">{unit.quiz.title}</span>
                                                        <StatusBadge status={unit.quiz.status} />
                                                        <span className="text-xs font-semibold text-ink-soft">
                                                            ({quizQuestionsCount} / 15-20 soal)
                                                        </span>
                                                    </div>
                                                    <TactileButton
                                                        variant="neutral"
                                                        href={`/admin/quizzes?unit_id=${unit.id}`}
                                                        className="min-h-11 px-3.5 text-xs"
                                                    >
                                                        Kelola Kuis Bagian
                                                    </TactileButton>
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                )}
                            </section>
                        );
                    })}
                </div>
            </div>
        </AppLayout>
    );
}
