import React from 'react';
import { RotateCcw, X } from 'lucide-react';

export default function WordOrder({
    question,
    value = null,
    onChange,
    disabled = false,
}) {
    const words = question.question_data?.words || [];
    const orderedIds = Array.isArray(value?.ordered_words) ? value.ordered_words : [];
    const wordMap = Object.fromEntries(words.map((w) => [w.id, w]));

    const emitOrder = (nextOrder) => {
        onChange(nextOrder.length > 0 ? { ordered_words: nextOrder } : null);
    };

    const handleAddWord = (wordId) => {
        if (disabled || orderedIds.includes(wordId)) return;
        emitOrder([...orderedIds, wordId]);
    };

    const handleRemoveWord = (wordId) => {
        if (disabled) return;
        emitOrder(orderedIds.filter((id) => id !== wordId));
    };

    const handleReset = () => {
        if (disabled) return;
        onChange(null);
    };

    return (
        <div className="space-y-4">
            <div className="space-y-2">
                <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-bold uppercase tracking-wider text-ink-soft">
                        Susunan Jawaban
                    </span>
                    {orderedIds.length > 0 && (
                        <button
                            type="button"
                            disabled={disabled}
                            onClick={handleReset}
                            className="inline-flex items-center gap-1.5 min-h-11 px-3 rounded-[10px] border border-border-control bg-surface text-xs font-bold text-ink-soft hover:text-ink disabled:opacity-40"
                        >
                            <RotateCcw className="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Atur Ulang</span>
                        </button>
                    )}
                </div>

                <div
                    role="region"
                    aria-label="Area susunan jawaban"
                    className="min-h-[68px] p-3.5 rounded-[16px] border-2 border-dashed border-border-control bg-surface-soft flex flex-wrap items-center gap-2"
                >
                    {orderedIds.length === 0 ? (
                        <span className="text-sm text-ink-soft">
                            Pilih balok kata di bawah secara berurutan untuk menyusun jawaban.
                        </span>
                    ) : (
                        orderedIds.map((wordId, idx) => {
                            const word = wordMap[wordId];
                            if (!word) return null;
                            return (
                                <button
                                    key={wordId}
                                    type="button"
                                    disabled={disabled}
                                    onClick={() => handleRemoveWord(wordId)}
                                    aria-label={`Hapus kata ${word.text} dari posisi ${idx + 1}`}
                                    className="inline-flex items-center gap-2 min-h-11 px-3.5 py-2 rounded-[12px] border-2 border-brand bg-surface-highlight text-sm font-bold text-ink hover:bg-brand-tint disabled:opacity-60"
                                >
                                    <span className="w-5 h-5 rounded-full bg-brand text-white text-xs font-bold flex items-center justify-center shrink-0">
                                        {idx + 1}
                                    </span>
                                    <span>{word.text}</span>
                                    <X className="w-4 h-4 text-brand shrink-0" aria-hidden="true" />
                                </button>
                            );
                        })
                    )}
                </div>
            </div>

            <div className="space-y-2">
                <span className="block text-xs font-bold uppercase tracking-wider text-ink-soft">
                    Bank Balok Kata
                </span>
                <div className="flex flex-wrap gap-2.5" role="group" aria-label={question.question_text}>
                    {words.map((word) => {
                        const isUsed = orderedIds.includes(word.id);
                        return (
                            <button
                                key={word.id}
                                type="button"
                                disabled={disabled || isUsed}
                                aria-pressed={isUsed}
                                onClick={() => handleAddWord(word.id)}
                                className={`min-h-11 px-4 py-2 rounded-[12px] border text-sm font-bold transition-colors ${
                                    isUsed
                                        ? 'border-dashed border-border-control bg-surface-soft text-ink-soft opacity-45 cursor-not-allowed'
                                        : 'border-border-control border-b-[3px] bg-surface text-ink hover:bg-surface-highlight active:translate-y-0.5'
                                }`}
                            >
                                {word.text}
                            </button>
                        );
                    })}
                </div>
            </div>
        </div>
    );
}
