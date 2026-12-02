<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveVocabularyRequest;
use App\Models\Vocabulary;
use App\Services\DictionaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DictionaryController extends Controller
{
    public function __construct(private DictionaryService $dictionary)
    {
    }

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));

        $query = Vocabulary::dictionary();
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('pasan_word', 'like', "%{$q}%")
                    ->orWhere('indonesian_meaning', 'like', "%{$q}%");
            });
        }

        $vocabularies = $query->get()
            ->sortBy(fn (Vocabulary $v) => mb_strtolower($v->pasan_word))
            ->map(fn (Vocabulary $v) => [
                'id' => $v->id,
                'pasan_word' => $v->pasan_word,
                'indonesian_meaning' => $v->indonesian_meaning,
                'source_note' => $v->source_note,
                'validation_status' => $v->validation_status->value,
            ])
            ->values();

        return Inertia::render('Admin/Dictionary', [
            'vocabularies' => $vocabularies,
            'filters' => ['q' => $q],
        ]);
    }

    public function store(SaveVocabularyRequest $request): RedirectResponse
    {
        $this->dictionary->save(null, $request->validated());

        return back()->with('success', 'Entri kamus berhasil ditambahkan sebagai Draf.');
    }

    public function update(SaveVocabularyRequest $request, Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->save($vocabulary, $request->validated());

        return back()->with('success', 'Entri kamus berhasil diperbarui dan kembali berstatus Draf.');
    }

    public function destroy(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->delete($vocabulary);

        return back()->with('success', 'Entri kamus berhasil dihapus.');
    }

    public function submitReview(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->submitForReview($vocabulary);

        return back()->with('success', 'Entri kamus diajukan ke antrean tinjauan Validator.');
    }

    public function cancelReview(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->cancelReview($vocabulary);

        return back()->with('success', 'Pengajuan entri kamus dibatalkan.');
    }
}
