<?php

namespace App\Http\Controllers\Validator;

use App\Http\Controllers\Controller;
use App\Models\Vocabulary;
use App\Services\DictionaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReferenceDictionaryController extends Controller
{
    public function __construct(private DictionaryService $dictionary)
    {
    }

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $query = Vocabulary::dictionary();

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('pasan_word', 'like', "%{$q}%")
                    ->orWhere('indonesian_meaning', 'like', "%{$q}%");
            });
        }

        if (in_array($status, ['draft', 'pending_review', 'approved', 'changes_requested'], true)) {
            $query->where('validation_status', $status);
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

        return Inertia::render('Validator/ReferenceDictionary', [
            'vocabularies' => $vocabularies,
            'filters' => [
                'q' => $q,
                'status' => $status,
            ],
        ]);
    }

    public function approve(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->approve($vocabulary);

        return back()->with('success', 'Entri kamus disetujui dan kini tampil bagi Pelajar.');
    }

    public function requestChanges(Vocabulary $vocabulary): RedirectResponse
    {
        $this->dictionary->requestChanges($vocabulary);

        return back()->with('success', 'Entri kamus dikembalikan ke Admin untuk direvisi.');
    }
}
