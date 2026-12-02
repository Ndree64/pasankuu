import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Plus, CopyPlus, Send, Globe, RotateCcw, Lock, AlertCircle } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import StatusBadge from '../../Components/UI/StatusBadge';
import ProgressBar from '../../Components/UI/ProgressBar';
import TactileButton from '../../Components/UI/TactileButton';
import EmptyState from '../../Components/UI/EmptyState';
import QuestionSummary, { questionTypeLabel } from '../../Components/UI/QuestionSummary';
import QuestionEditor from '../../Components/Admin/QuestionEditor';

export default function Quizzes({
    units,
    selected_unit_id,
    unit_lessons,
    lesson_question_bank = [],
    selected_quiz,
}) {
    const { errors } = usePage().props;
    const [showAdd, setShowAdd] = useState(false);
    const [showImport, setShowImport] = useState(false);
    const [selectedImportIds, setSelectedImportIds] = useState([]);
    const [importing, setImporting] = useState(false);
    const [editingId, setEditingId] = useState(null);

    const questionCount = selected_quiz?.questions?.length || 0;
    const isCountValid = questionCount >= 15 && questionCount <= 20;
    const remainingSlots = Math.max(0, 20 - questionCount);
    const totalLessonQuestions = lesson_question_bank.reduce(
        (sum, lesson) => sum + (lesson.questions?.length || 0),
        0
    );
    const existingQuestionTexts = new Set(
        (selected_quiz?.questions || []).map((q) => q.question_text)
    );

    const toggleImportId = (questionId) => {
        setSelectedImportIds((prev) =>
            prev.includes(questionId)
                ? prev.filter((id) => id !== questionId)
                : [...prev, questionId]
        );
    };

    const handleImportSubmit = (e) => {
        e.preventDefault();
        if (!selected_quiz || selectedImportIds.length === 0 || selectedImportIds.length > remainingSlots) {
            return;
        }
        setImporting(true);
        router.post(
            `/admin/quizzes/${selected_quiz.id}/questions/import`,
            { lesson_question_ids: selectedImportIds },
            {
                preserveScroll: true,
                onFinish: () => setImporting(false),
                onSuccess: () => {
                    setShowImport(false);
                    setSelectedImportIds([]);
                },
            }
        );
    };

    return (
        <AppLayout>
            <Head title="Manajemen Kuis Bagian" />

            <div className="space-y-6">
                <Link
                    href="/admin/units"
                    className="inline-flex items-center gap-1.5 min-h-11 text-sm font-bold text-ink-soft hover:text-ink"
                >
                    <ArrowLeft className="w-4 h-4" aria-hidden="true" />
                    <span>Kembali ke Kurikulum</span>
                </Link>

                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="font-display text-2xl sm:text-[28px] font-bold text-ink">
                            Manajemen Kuis Bagian
                        </h1>
                        <p className="text-sm text-ink-soft mt-1">
                            Setiap Kuis Bagian wajib berisi 15 sampai 20 soal dan dipetakan ke satu pelajaran sumber utama.
                        </p>
                    </div>

                    <div>
                        <label htmlFor="unit_selector" className="sr-only">
                            Pilih Bagian
                        </label>
                        <select
                            id="unit_selector"
                            value={selected_unit_id || ''}
                            onChange={(e) => {
                                setShowAdd(false);
                                setShowImport(false);
                                setSelectedImportIds([]);
                                router.get('/admin/quizzes', { unit_id: e.target.value });
                            }}
                            className="h-12 px-4 rounded-[12px] border border-border-control bg-surface font-semibold text-sm text-ink"
                        >
                            {units.map((u) => (
                                <option key={u.id} value={u.id}>
                                    Bagian {u.order_number}: {u.title}
                                </option>
                            ))}
                        </select>
                    </div>
                </div>

                {selected_quiz && (
                    <div className="space-y-5">
                        <div className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 space-y-4">
                            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                                <div className="space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h2 className="font-display text-xl font-bold text-ink">{selected_quiz.title}</h2>
                                        <StatusBadge status={selected_quiz.status} />
                                    </div>
                                    <p className={`text-sm font-semibold ${isCountValid ? 'text-success' : 'text-brand'}`}>
                                        Jumlah soal saat ini: {questionCount} / 15 sampai 20 soal
                                    </p>
                                </div>

                                <div className="flex flex-wrap gap-2">
                                    {(selected_quiz.status === 'draft' || selected_quiz.status === 'changes_requested') && (
                                        <TactileButton
                                            variant="accent"
                                            onClick={() => router.post(`/admin/quizzes/${selected_quiz.id}/submit-review`)}
                                        >
                                            <Send className="w-4 h-4" aria-hidden="true" />
                                            <span>Ajukan Validasi</span>
                                        </TactileButton>
                                    )}
                                    {selected_quiz.status === 'pending_review' && (
                                        <TactileButton
                                            variant="neutral"
                                            onClick={() => router.post(`/admin/quizzes/${selected_quiz.id}/cancel-review`)}
                                        >
                                            <RotateCcw className="w-4 h-4" aria-hidden="true" />
                                            <span>Batalkan Pengajuan</span>
                                        </TactileButton>
                                    )}
                                    {selected_quiz.status === 'approved' && (
                                        <TactileButton
                                            variant="success"
                                            onClick={() => router.post(`/admin/quizzes/${selected_quiz.id}/publish`)}
                                        >
                                            <Globe className="w-4 h-4" aria-hidden="true" />
                                            <span>Terbitkan Kuis</span>
                                        </TactileButton>
                                    )}
                                </div>
                            </div>

                            <ProgressBar
                                value={Math.min(15, questionCount)}
                                max={15}
                                tone={isCountValid ? 'success' : 'accent'}
                                label="Kelengkapan minimal 15 soal Kuis Bagian"
                            />
                        </div>

                        {selected_quiz.is_locked && (
                            <div className="bg-accent-tint border-2 border-accent-border rounded-[16px] p-4 flex items-center gap-3">
                                <Lock className="w-5 h-5 text-ink shrink-0" aria-hidden="true" />
                                <p className="text-sm font-semibold text-ink">
                                    Kuis sedang menunggu tinjauan Validator dan terkunci dari perubahan.
                                </p>
                            </div>
                        )}

                        {!isCountValid && (
                            <div className="bg-brand-tint border border-brand rounded-[16px] p-4 flex items-center gap-2.5 text-sm font-semibold text-brand">
                                <AlertCircle className="w-5 h-5 shrink-0" aria-hidden="true" />
                                <span>Tambahkan soal hingga berjumlah 15 sampai 20 soal sebelum mengajukan validasi.</span>
                            </div>
                        )}

                        {!selected_quiz.is_locked && questionCount < 20 && (
                            <div className="space-y-4">
                                {showImport ? (
                                    <form
                                        onSubmit={handleImportSubmit}
                                        className="bg-surface border border-border-subtle rounded-[20px] shadow-focal p-5 space-y-4"
                                    >
                                        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 border-b border-border-subtle">
                                            <div>
                                                <h3 className="font-display text-lg font-bold text-ink">
                                                    Ambil dari Soal Pelajaran
                                                </h3>
                                                <p className="text-xs text-ink-soft">
                                                    Pilih soal dari pelajaran pada bagian ini (semua status diterima) untuk disalin ke kuis. Dipilih:{' '}
                                                    <strong className="text-ink">{selectedImportIds.length}</strong> | Sisa slot:{' '}
                                                    <strong className="text-ink">{remainingSlots} soal</strong>
                                                </p>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setShowImport(false);
                                                    setSelectedImportIds([]);
                                                }}
                                                className="self-start sm:self-auto min-h-11 px-3 rounded-[10px] border border-border-control bg-surface text-xs font-bold text-ink"
                                            >
                                                Tutup
                                            </button>
                                        </div>

                                        {(errors?.lesson_question_ids || errors?.questions) && (
                                            <div role="alert" className="p-3 rounded-[12px] bg-brand-tint border border-brand text-xs font-semibold text-brand flex items-start gap-2">
                                                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" aria-hidden="true" />
                                                <span>{errors.lesson_question_ids || errors.questions}</span>
                                            </div>
                                        )}

                                        {totalLessonQuestions === 0 ? (
                                            <EmptyState
                                                title="Belum ada soal di pelajaran pada bagian ini"
                                                description="Tambahkan soal latihan pada pelajaran terlebih dahulu atau gunakan tombol Tambah Soal Manual."
                                                actionLabel="Kelola Pelajaran di Kurikulum"
                                                actionHref="/admin/units"
                                            />
                                        ) : (
                                            <div className="space-y-4 max-h-[480px] overflow-y-auto pr-1">
                                                {lesson_question_bank.map((lesson) => {
                                                    if (!lesson.questions || lesson.questions.length === 0) {
                                                        return null;
                                                    }

                                                    return (
                                                        <div key={lesson.lesson_id} className="space-y-2.5">
                                                            <div className="flex flex-wrap items-center justify-between gap-2 px-1">
                                                                <div className="flex flex-wrap items-center gap-2">
                                                                    <span className="text-sm font-bold text-ink">
                                                                        Pelajaran {lesson.order_number}: {lesson.title}
                                                                    </span>
                                                                    <StatusBadge status={lesson.status} />
                                                                </div>
                                                                <span className="text-xs font-semibold text-ink-soft">
                                                                    {lesson.questions.length} soal
                                                                </span>
                                                            </div>

                                                            <div className="space-y-2">
                                                                {lesson.questions.map((q) => {
                                                                    const isChecked = selectedImportIds.includes(q.id);
                                                                    const alreadyInQuiz = existingQuestionTexts.has(q.question_text);

                                                                    return (
                                                                        <label
                                                                            key={q.id}
                                                                            className={`flex items-start gap-3 p-3.5 rounded-[12px] border cursor-pointer transition-colors min-h-11 ${
                                                                                isChecked
                                                                                    ? 'bg-surface-highlight border-2 border-brand'
                                                                                    : 'bg-surface-soft border-border-subtle hover:bg-surface'
                                                                            }`}
                                                                        >
                                                                            <input
                                                                                type="checkbox"
                                                                                checked={isChecked}
                                                                                disabled={importing}
                                                                                onChange={() => toggleImportId(q.id)}
                                                                                className="mt-1 w-4 h-4 accent-brand shrink-0"
                                                                            />
                                                                            <div className="flex-1 space-y-1 min-w-0">
                                                                                <div className="flex flex-wrap items-center gap-2">
                                                                                    <span className="text-xs font-bold text-ink-soft">
                                                                                        {questionTypeLabel(q.question_type)} | {q.points} poin
                                                                                    </span>
                                                                                    {alreadyInQuiz && (
                                                                                        <span className="px-2 py-0.5 rounded-[6px] bg-accent-tint border border-accent-border text-[11px] font-bold text-ink">
                                                                                            Sudah ada di kuis
                                                                                        </span>
                                                                                    )}
                                                                                </div>
                                                                                <p className="text-sm font-semibold text-ink">
                                                                                    {q.question_text}
                                                                                </p>
                                                                            </div>
                                                                        </label>
                                                                    );
                                                                })}
                                                            </div>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        )}

                                        {selectedImportIds.length > remainingSlots && (
                                            <div role="alert" className="p-3 rounded-[12px] bg-brand-tint border border-brand text-xs font-semibold text-brand flex items-center gap-2">
                                                <AlertCircle className="w-4 h-4 shrink-0" aria-hidden="true" />
                                                <span>
                                                    Jumlah pilihan ({selectedImportIds.length}) melebihi sisa kuota ({remainingSlots} soal). Kurangi pilihan Anda.
                                                </span>
                                            </div>
                                        )}

                                        <div className="flex flex-wrap justify-end gap-2 pt-2 border-t border-border-subtle">
                                            <TactileButton
                                                variant="neutral"
                                                disabled={importing}
                                                onClick={() => {
                                                    setShowImport(false);
                                                    setSelectedImportIds([]);
                                                }}
                                            >
                                                Batal
                                            </TactileButton>
                                            <TactileButton
                                                type="submit"
                                                variant="brand"
                                                disabled={
                                                    importing ||
                                                    selectedImportIds.length === 0 ||
                                                    selectedImportIds.length > remainingSlots
                                                }
                                            >
                                                <CopyPlus className="w-4 h-4" aria-hidden="true" />
                                                <span>
                                                    {importing
                                                        ? 'Menyalin Soal...'
                                                        : `Salin ${selectedImportIds.length} Soal ke Kuis`}
                                                </span>
                                            </TactileButton>
                                        </div>
                                    </form>
                                ) : showAdd ? (
                                    <QuestionEditor
                                        unitLessons={unit_lessons}
                                        disabled={selected_quiz.is_locked}
                                        errors={errors}
                                        onCancel={() => setShowAdd(false)}
                                        onSubmit={(payload) => {
                                            router.post(`/admin/quizzes/${selected_quiz.id}/questions`, payload, {
                                                onSuccess: () => setShowAdd(false),
                                            });
                                        }}
                                    />
                                ) : (
                                    <div className="flex flex-wrap gap-2.5">
                                        <TactileButton
                                            variant="brand"
                                            onClick={() => {
                                                setShowAdd(false);
                                                setShowImport(true);
                                            }}
                                        >
                                            <CopyPlus className="w-4 h-4" aria-hidden="true" />
                                            <span>Ambil dari Soal Pelajaran</span>
                                        </TactileButton>
                                        <TactileButton
                                            variant="neutral"
                                            onClick={() => {
                                                setShowImport(false);
                                                setShowAdd(true);
                                            }}
                                        >
                                            <Plus className="w-4 h-4" aria-hidden="true" />
                                            <span>Tambah Soal Manual</span>
                                        </TactileButton>
                                    </div>
                                )}
                            </div>
                        )}

                        {selected_quiz.questions.length === 0 ? (
                            <EmptyState
                                title="Belum ada soal di Kuis Bagian ini"
                                description="Mulai tambahkan soal terstruktur dan petakan masing-masing ke pelajaran sumber utama untuk rekomendasi remedial."
                            />
                        ) : (
                            <div className="space-y-3">
                                {selected_quiz.questions.map((q) => (
                                    <div key={q.id} className="bg-surface border border-border-subtle rounded-[16px] p-5 space-y-3">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="text-xs font-bold text-ink-soft">
                                                Soal #{q.order_number} | {questionTypeLabel(q.question_type)} | Sumber: {q.primary_lesson_title} | {q.points} poin
                                            </div>
                                            <div className="flex gap-2">
                                                <button
                                                    type="button"
                                                    disabled={selected_quiz.is_locked}
                                                    onClick={() => setEditingId(editingId === q.id ? null : q.id)}
                                                    className="min-h-11 px-3 rounded-[10px] border border-border-control bg-surface text-xs font-bold"
                                                >
                                                    Ubah
                                                </button>
                                                <button
                                                    type="button"
                                                    disabled={selected_quiz.is_locked}
                                                    onClick={() => router.delete(`/admin/quiz-questions/${q.id}`)}
                                                    className="min-h-11 px-3 rounded-[10px] bg-brand-tint text-xs font-bold text-brand"
                                                >
                                                    Hapus
                                                </button>
                                            </div>
                                        </div>
                                        <p className="font-semibold text-ink">{q.question_text}</p>
                                        <QuestionSummary question={q} />

                                        {editingId === q.id && (
                                            <QuestionEditor
                                                initialQuestion={q}
                                                unitLessons={unit_lessons}
                                                disabled={selected_quiz.is_locked}
                                                errors={errors}
                                                onCancel={() => setEditingId(null)}
                                                onSubmit={(payload) => {
                                                    router.put(`/admin/quiz-questions/${q.id}`, payload, {
                                                        onSuccess: () => setEditingId(null),
                                                    });
                                                }}
                                            />
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
