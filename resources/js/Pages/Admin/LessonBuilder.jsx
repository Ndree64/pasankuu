import React, { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Lock,
    ArrowUp,
    ArrowDown,
    ArrowLeft,
    Plus,
    Trash2,
    Send,
    Globe,
    RotateCcw,
    BookOpen,
    HelpCircle,
    AlertCircle,
} from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';
import QuestionSummary, { questionTypeLabel } from '../../Components/UI/QuestionSummary';
import QuestionEditor from '../../Components/Admin/QuestionEditor';

function MaterialEditor({ activity, disabled }) {
    const initial = activity.material || {};
    const form = useForm({
        title: activity.title || '',
        instruction: activity.instruction || '',
        content: initial.content || '',
        explanation: initial.explanation || '',
        estimated_duration: initial.estimated_duration ?? 60,
        vocabularies: (initial.vocabularies || []).map((v) => ({
            pasan_word: v.pasan_word || '',
            indonesian_meaning: v.indonesian_meaning || '',
            category: v.category || '',
            source_note: v.source_note || '',
        })),
        examples: (initial.examples || []).map((ex) => ({
            pasan_text: ex.pasan_text || '',
            indonesian_translation: ex.indonesian_translation || '',
        })),
    });

    const materialErrors = Object.entries(form.errors).filter(([, msg]) => Boolean(msg));

    const handleSave = (e) => {
        e.preventDefault();
        form.put(`/admin/activities/${activity.id}/material`);
    };

    return (
        <form onSubmit={handleSave} className="space-y-4 pt-3 border-t border-border-subtle">
            {materialErrors.length > 0 && (
                <div role="alert" className="p-3 rounded-[12px] bg-brand-tint border border-brand text-xs font-semibold text-brand space-y-1">
                    {materialErrors.map(([key, msg]) => (
                        <div key={key} className="flex items-start gap-2">
                            <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" aria-hidden="true" />
                            <span>{msg}</span>
                        </div>
                    ))}
                </div>
            )}

            <div className="grid grid-cols-1 sm:grid-cols-4 gap-3">
                <div className="sm:col-span-3">
                    <label htmlFor={`mat_title_${activity.id}`} className="block text-sm font-semibold text-ink mb-1">
                        Judul Aktivitas Materi
                    </label>
                    <input
                        id={`mat_title_${activity.id}`}
                        type="text"
                        value={form.data.title}
                        disabled={disabled}
                        onChange={(e) => form.setData('title', e.target.value)}
                        className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                        required
                    />
                </div>
                <div>
                    <label htmlFor={`dur_${activity.id}`} className="block text-sm font-semibold text-ink mb-1">
                        Estimasi (detik)
                    </label>
                    <input
                        id={`dur_${activity.id}`}
                        type="number"
                        min={10}
                        value={form.data.estimated_duration}
                        disabled={disabled}
                        onChange={(e) => form.setData('estimated_duration', Number(e.target.value) || 60)}
                        className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                    />
                </div>
            </div>

            <div>
                <label htmlFor={`inst_${activity.id}`} className="block text-sm font-semibold text-ink mb-1">
                    Instruksi Belajar (opsional)
                </label>
                <input
                    id={`inst_${activity.id}`}
                    type="text"
                    value={form.data.instruction}
                    disabled={disabled}
                    onChange={(e) => form.setData('instruction', e.target.value)}
                    placeholder="Arahan singkat sebelum Pelajar membaca materi"
                    className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                />
            </div>

            <div>
                <label htmlFor={`content_${activity.id}`} className="block text-sm font-semibold text-ink mb-1">
                    Isi Materi Singkat
                </label>
                <textarea
                    id={`content_${activity.id}`}
                    rows={3}
                    value={form.data.content}
                    disabled={disabled}
                    onChange={(e) => form.setData('content', e.target.value)}
                    placeholder="Tuliskan penjelasan materi singkat Bahasa Pasan"
                    className="w-full p-3 rounded-[12px] border border-border-control bg-surface text-sm"
                    required
                />
            </div>

            <div>
                <label htmlFor={`exp_${activity.id}`} className="block text-sm font-semibold text-ink mb-1">
                    Kotak Catatan (opsional)
                </label>
                <input
                    id={`exp_${activity.id}`}
                    type="text"
                    value={form.data.explanation}
                    disabled={disabled}
                    onChange={(e) => form.setData('explanation', e.target.value)}
                    placeholder="Catatan penggunaan atau konteks budaya"
                    className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                />
            </div>

            {/* Kosakata */}
            <div className="space-y-2">
                <div className="flex items-center justify-between">
                    <span className="text-sm font-semibold text-ink">Daftar Kosakata</span>
                    <button
                        type="button"
                        disabled={disabled}
                        onClick={() =>
                            form.setData('vocabularies', [
                                ...form.data.vocabularies,
                                { pasan_word: '', indonesian_meaning: '', category: '', source_note: '' },
                            ])
                        }
                        className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold"
                    >
                        <Plus className="w-4 h-4" aria-hidden="true" />
                        Tambah Kosakata
                    </button>
                </div>
                {form.data.vocabularies.map((v, idx) => (
                    <div key={idx} className="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                        <input
                            type="text"
                            value={v.pasan_word}
                            disabled={disabled}
                            onChange={(e) => {
                                const next = [...form.data.vocabularies];
                                next[idx] = { ...v, pasan_word: e.target.value };
                                form.setData('vocabularies', next);
                            }}
                            placeholder="Kata Bahasa Pasan"
                            className="sm:col-span-3 h-11 px-3 rounded-[10px] border border-border-control bg-surface text-sm"
                            required
                        />
                        <input
                            type="text"
                            value={v.indonesian_meaning}
                            disabled={disabled}
                            onChange={(e) => {
                                const next = [...form.data.vocabularies];
                                next[idx] = { ...v, indonesian_meaning: e.target.value };
                                form.setData('vocabularies', next);
                            }}
                            placeholder="Arti Bahasa Indonesia"
                            className="sm:col-span-4 h-11 px-3 rounded-[10px] border border-border-control bg-surface text-sm"
                            required
                        />
                        <input
                            type="text"
                            value={v.category || ''}
                            disabled={disabled}
                            onChange={(e) => {
                                const next = [...form.data.vocabularies];
                                next[idx] = { ...v, category: e.target.value };
                                form.setData('vocabularies', next);
                            }}
                            placeholder="Kategori"
                            className="sm:col-span-2 h-11 px-3 rounded-[10px] border border-border-control bg-surface text-sm"
                        />
                        <input
                            type="text"
                            value={v.source_note || ''}
                            disabled={disabled}
                            onChange={(e) => {
                                const next = [...form.data.vocabularies];
                                next[idx] = { ...v, source_note: e.target.value };
                                form.setData('vocabularies', next);
                            }}
                            placeholder="Catatan sumber (opsional)"
                            className="sm:col-span-2 h-11 px-3 rounded-[10px] border border-border-control bg-surface text-sm"
                        />
                        <button
                            type="button"
                            disabled={disabled}
                            onClick={() => form.setData('vocabularies', form.data.vocabularies.filter((_, i) => i !== idx))}
                            aria-label="Hapus kosakata"
                            className="sm:col-span-1 min-h-11 flex items-center justify-center text-brand"
                        >
                            <Trash2 className="w-4 h-4" aria-hidden="true" />
                        </button>
                    </div>
                ))}
            </div>

            {/* Contoh Kalimat */}
            <div className="space-y-2">
                <div className="flex items-center justify-between">
                    <span className="text-sm font-semibold text-ink">Contoh Kalimat</span>
                    <button
                        type="button"
                        disabled={disabled}
                        onClick={() =>
                            form.setData('examples', [...form.data.examples, { pasan_text: '', indonesian_translation: '' }])
                        }
                        className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold"
                    >
                        <Plus className="w-4 h-4" aria-hidden="true" />
                        Tambah Contoh
                    </button>
                </div>
                {form.data.examples.map((ex, idx) => (
                    <div key={idx} className="grid grid-cols-1 sm:grid-cols-11 gap-2 items-center">
                        <input
                            type="text"
                            value={ex.pasan_text}
                            disabled={disabled}
                            onChange={(e) => {
                                const next = [...form.data.examples];
                                next[idx] = { ...ex, pasan_text: e.target.value };
                                form.setData('examples', next);
                            }}
                            placeholder="Kalimat Bahasa Pasan"
                            className="sm:col-span-5 h-11 px-3 rounded-[10px] border border-border-control bg-surface text-sm"
                            required
                        />
                        <input
                            type="text"
                            value={ex.indonesian_translation}
                            disabled={disabled}
                            onChange={(e) => {
                                const next = [...form.data.examples];
                                next[idx] = { ...ex, indonesian_translation: e.target.value };
                                form.setData('examples', next);
                            }}
                            placeholder="Terjemahan Bahasa Indonesia"
                            className="sm:col-span-5 h-11 px-3 rounded-[10px] border border-border-control bg-surface text-sm"
                            required
                        />
                        <button
                            type="button"
                            disabled={disabled}
                            onClick={() => form.setData('examples', form.data.examples.filter((_, i) => i !== idx))}
                            aria-label="Hapus contoh kalimat"
                            className="sm:col-span-1 min-h-11 flex items-center justify-center text-brand"
                        >
                            <Trash2 className="w-4 h-4" aria-hidden="true" />
                        </button>
                    </div>
                ))}
            </div>

            <div className="flex justify-end">
                <TactileButton type="submit" variant="brand" disabled={disabled || form.processing}>
                    {form.processing ? 'Menyimpan...' : 'Simpan Materi'}
                </TactileButton>
            </div>
        </form>
    );
}

function AddActivityForm({ lessonId, disabled, form }) {
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/admin/lessons/${lessonId}/activities`, {
                    preserveScroll: true,
                    onSuccess: () => form.reset('title', 'instruction'),
                });
            }}
            className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3"
        >
            <h3 className="font-display text-lg font-bold text-ink">Tambah Aktivitas Baru</h3>
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label htmlFor="act_type" className="block text-xs font-semibold text-ink mb-1">
                        Jenis Aktivitas
                    </label>
                    <select
                        id="act_type"
                        value={form.data.activity_type}
                        disabled={disabled}
                        onChange={(e) => form.setData('activity_type', e.target.value)}
                        className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                    >
                        <option value="material">Materi Singkat</option>
                        <option value="exercise">Latihan Interaktif</option>
                    </select>
                </div>
                <div className="sm:col-span-2">
                    <label htmlFor="act_title" className="block text-xs font-semibold text-ink mb-1">
                        Judul Aktivitas
                    </label>
                    <input
                        id="act_title"
                        type="text"
                        value={form.data.title}
                        disabled={disabled}
                        onChange={(e) => form.setData('title', e.target.value)}
                        placeholder="Contoh: Pengenalan Sapaan Pagi"
                        className="w-full h-11 px-3 rounded-[12px] border border-border-control bg-surface text-sm"
                        required
                    />
                </div>
            </div>
            <div className="flex justify-end">
                <TactileButton type="submit" variant="brand" disabled={disabled || form.processing}>
                    <Plus className="w-4 h-4" aria-hidden="true" />
                    <span>{form.processing ? 'Menambahkan...' : 'Tambah Aktivitas'}</span>
                </TactileButton>
            </div>
        </form>
    );
}

export default function LessonBuilder({ lesson, activities, is_locked, reviews }) {
    const { errors } = usePage().props;
    const [addingQuestionFor, setAddingQuestionFor] = useState(null);
    const [editingQuestion, setEditingQuestion] = useState(null);

    const metaForm = useForm({
        title: lesson.title,
        description: lesson.description || '',
        objective: lesson.objective || '',
    });

    const newActivityForm = useForm({
        activity_type: 'material',
        title: '',
        instruction: '',
    });

    const moveActivity = (index, direction) => {
        const targetIndex = index + direction;
        if (targetIndex < 0 || targetIndex >= activities.length) return;
        const reordered = [...activities];
        const [moved] = reordered.splice(index, 1);
        reordered.splice(targetIndex, 0, moved);
        router.patch(`/admin/lessons/${lesson.id}/activities/reorder`, {
            ordered_ids: reordered.map((a) => a.id),
        });
    };

    return (
        <AppLayout>
            <Head title={`Kelola Pelajaran: ${lesson.title}`} />

            <div className="space-y-6">
                <Link
                    href="/admin/units"
                    className="inline-flex items-center gap-1.5 min-h-11 text-sm font-bold text-ink-soft hover:text-ink"
                >
                    <ArrowLeft className="w-4 h-4" aria-hidden="true" />
                    <span>Kembali ke Daftar Bagian & Pelajaran</span>
                </Link>

                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-wider text-ink-soft">
                            Bagian {lesson.unit_order}: {lesson.unit_title} / Pelajaran {lesson.unit_order}.{lesson.order_number} (v{lesson.content_version})
                        </p>
                        <div className="flex flex-wrap items-center gap-2.5 mt-1">
                            <h1 className="font-display text-2xl font-bold text-ink">{lesson.title}</h1>
                            <StatusBadge status={lesson.status} />
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {(lesson.status === 'draft' || lesson.status === 'changes_requested') && (
                            <TactileButton
                                variant="accent"
                                onClick={() => router.post(`/admin/lessons/${lesson.id}/submit-review`)}
                            >
                                <Send className="w-4 h-4" aria-hidden="true" />
                                <span>Ajukan Validasi</span>
                            </TactileButton>
                        )}
                        {lesson.status === 'pending_review' && (
                            <TactileButton
                                variant="neutral"
                                onClick={() => router.post(`/admin/lessons/${lesson.id}/cancel-review`)}
                            >
                                <RotateCcw className="w-4 h-4" aria-hidden="true" />
                                <span>Batalkan Pengajuan</span>
                            </TactileButton>
                        )}
                        {lesson.status === 'approved' && (
                            <TactileButton
                                variant="success"
                                onClick={() => router.post(`/admin/lessons/${lesson.id}/publish`)}
                            >
                                <Globe className="w-4 h-4" aria-hidden="true" />
                                <span>Terbitkan Pelajaran</span>
                            </TactileButton>
                        )}
                    </div>
                </div>

                {is_locked && (
                    <div className="bg-accent-tint border-2 border-accent-border rounded-[16px] p-4 flex items-center gap-3">
                        <Lock className="w-5 h-5 text-ink shrink-0" aria-hidden="true" />
                        <p className="text-sm font-semibold text-ink">
                            Pelajaran sedang berstatus Menunggu Tinjauan dan terkunci dari perubahan hingga Validator memberi keputusan atau pengajuan dibatalkan.
                        </p>
                    </div>
                )}

                {lesson.status === 'published' && (
                    <div className="bg-surface-soft border border-border-control rounded-[16px] p-4 text-sm text-ink-soft">
                        Catatan: mengubah pelajaran berstatus Terbit akan menaikkan versi konten otomatis dan mengembalikan status ke Draf untuk validasi ulang.
                    </div>
                )}

                {reviews.length > 0 && reviews[0].review_note && (
                    <div className="bg-brand-tint border border-brand rounded-[16px] p-4 text-sm text-ink">
                        <p className="font-bold text-brand">Catatan Validator Terakhir ({reviews[0].reviewer_name || 'Validator'}):</p>
                        <p className="mt-1">{reviews[0].review_note}</p>
                    </div>
                )}

                <div className="space-y-6">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                metaForm.put(`/admin/lessons/${lesson.id}`);
                            }}
                            className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-4"
                        >
                            <h2 className="font-display text-lg font-bold text-ink">Identitas Pelajaran</h2>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label htmlFor="lesson_title" className="block text-sm font-semibold text-ink mb-1">
                                        Judul Pelajaran
                                    </label>
                                    <input
                                        id="lesson_title"
                                        type="text"
                                        value={metaForm.data.title}
                                        disabled={is_locked}
                                        onChange={(e) => metaForm.setData('title', e.target.value)}
                                        className="w-full h-11 px-3 rounded-[12px] border border-border-control text-sm"
                                        required
                                    />
                                </div>
                                <div>
                                    <label htmlFor="lesson_objective" className="block text-sm font-semibold text-ink mb-1">
                                        Tujuan Belajar
                                    </label>
                                    <input
                                        id="lesson_objective"
                                        type="text"
                                        value={metaForm.data.objective}
                                        disabled={is_locked}
                                        onChange={(e) => metaForm.setData('objective', e.target.value)}
                                        className="w-full h-11 px-3 rounded-[12px] border border-border-control text-sm"
                                    />
                                </div>
                            </div>
                            <div>
                                <label htmlFor="lesson_desc" className="block text-sm font-semibold text-ink mb-1">
                                    Deskripsi Singkat
                                </label>
                                <textarea
                                    id="lesson_desc"
                                    rows={2}
                                    value={metaForm.data.description}
                                    disabled={is_locked}
                                    onChange={(e) => metaForm.setData('description', e.target.value)}
                                    className="w-full p-3 rounded-[12px] border border-border-control text-sm"
                                />
                            </div>
                            <div className="flex justify-end">
                                <TactileButton type="submit" variant="brand" disabled={is_locked || metaForm.processing}>
                                    Simpan Identitas
                                </TactileButton>
                            </div>
                        </form>

                        {activities.length === 0 ? (
                            <EmptyState
                                title="Pelajaran belum memiliki aktivitas"
                                description="Gunakan formulir Tambah Aktivitas Baru di bawah untuk menambahkan Materi Singkat atau Latihan Interaktif."
                            />
                        ) : (
                            activities.map((activity, idx) => (
                                <section
                                    key={activity.id}
                                    id={`activity-${activity.id}`}
                                    className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-4"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex items-center gap-2.5">
                                            {activity.activity_type === 'material' ? (
                                                <BookOpen className="w-5 h-5 text-brand" aria-hidden="true" />
                                            ) : (
                                                <HelpCircle className="w-5 h-5 text-accent-lip" aria-hidden="true" />
                                            )}
                                            <div>
                                                <span className="text-xs font-bold uppercase text-ink-soft">
                                                    Aktivitas {activity.order_number}: {activity.activity_type === 'material' ? 'Materi' : 'Latihan'}
                                                </span>
                                                <h3 className="font-display text-lg font-bold text-ink">{activity.title}</h3>
                                            </div>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <button
                                                type="button"
                                                disabled={is_locked || idx === 0}
                                                onClick={() => moveActivity(idx, -1)}
                                                aria-label={`Naikkan ${activity.title}`}
                                                className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold text-ink disabled:opacity-40"
                                            >
                                                <ArrowUp className="w-4 h-4" aria-hidden="true" />
                                                <span>Naik</span>
                                            </button>
                                            <button
                                                type="button"
                                                disabled={is_locked || idx === activities.length - 1}
                                                onClick={() => moveActivity(idx, 1)}
                                                aria-label={`Turunkan ${activity.title}`}
                                                className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] border border-border-control bg-surface text-xs font-bold text-ink disabled:opacity-40"
                                            >
                                                <ArrowDown className="w-4 h-4" aria-hidden="true" />
                                                <span>Turun</span>
                                            </button>
                                            <button
                                                type="button"
                                                disabled={is_locked}
                                                onClick={() => router.delete(`/admin/activities/${activity.id}`)}
                                                className="inline-flex items-center gap-1 min-h-11 px-3 rounded-[12px] text-xs font-bold text-brand hover:bg-brand-tint disabled:opacity-40"
                                            >
                                                <Trash2 className="w-4 h-4" aria-hidden="true" />
                                                <span>Hapus Aktivitas</span>
                                            </button>
                                        </div>
                                    </div>

                                    {activity.activity_type === 'material' ? (
                                        <MaterialEditor activity={activity} disabled={is_locked} />
                                    ) : (
                                        <div className="space-y-3 pt-3 border-t border-border-subtle">
                                            {activity.questions.map((q) => (
                                                <div key={q.id} className="p-4 rounded-[12px] bg-surface-soft border border-border-subtle space-y-3">
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <span className="text-xs font-bold text-ink-soft">
                                                            Soal #{q.order_number} | {questionTypeLabel(q.question_type)} | {q.points} poin
                                                        </span>
                                                        <div className="flex gap-2">
                                                            <button
                                                                type="button"
                                                                disabled={is_locked}
                                                                onClick={() => setEditingQuestion(editingQuestion?.id === q.id ? null : q)}
                                                                className="min-h-11 px-3 rounded-[10px] border border-border-control bg-surface text-xs font-bold text-ink"
                                                            >
                                                                Ubah
                                                            </button>
                                                            <button
                                                                type="button"
                                                                disabled={is_locked}
                                                                onClick={() => router.delete(`/admin/lesson-questions/${q.id}`)}
                                                                className="min-h-11 px-3 rounded-[10px] bg-brand-tint text-xs font-bold text-brand"
                                                            >
                                                                Hapus
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <p className="font-semibold text-ink text-sm">{q.question_text}</p>
                                                    <QuestionSummary question={q} />

                                                    {editingQuestion?.id === q.id && (
                                                        <QuestionEditor
                                                            initialQuestion={q}
                                                            disabled={is_locked}
                                                            errors={errors}
                                                            onCancel={() => setEditingQuestion(null)}
                                                            onSubmit={(payload) => {
                                                                router.put(`/admin/lesson-questions/${q.id}`, payload, {
                                                                    onSuccess: () => setEditingQuestion(null),
                                                                });
                                                            }}
                                                        />
                                                    )}
                                                </div>
                                            ))}

                                            {addingQuestionFor === activity.id ? (
                                                <QuestionEditor
                                                    disabled={is_locked}
                                                    errors={errors}
                                                    onCancel={() => setAddingQuestionFor(null)}
                                                    onSubmit={(payload) => {
                                                        router.post(`/admin/activities/${activity.id}/questions`, payload, {
                                                            onSuccess: () => setAddingQuestionFor(null),
                                                        });
                                                    }}
                                                />
                                            ) : (
                                                <TactileButton
                                                    variant="neutral"
                                                    disabled={is_locked}
                                                    onClick={() => setAddingQuestionFor(activity.id)}
                                                >
                                                    <Plus className="w-4 h-4" aria-hidden="true" />
                                                    <span>Tambah Soal Latihan</span>
                                                </TactileButton>
                                            )}
                                        </div>
                                    )}
                                </section>
                            ))
                        )}

                        <AddActivityForm
                            lessonId={lesson.id}
                            disabled={is_locked}
                            form={newActivityForm}
                        />
                    </div>
            </div>
        </AppLayout>
    );
}
