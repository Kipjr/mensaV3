<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Models\\Faq;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;

class FaqController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Faq::query()->orderBy('id')->get(['id', 'question', 'answer']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:191'],
            'answer' => ['required', 'string'],
        ]);

        $faq = new Faq();
        $faq->question = $validated['question'];
        $faq->answer = $validated['answer'];
        $faq->lastEditedBy()->associate($request->user());
        $faq->save();

        return response()->json(['data' => $faq->only(['id', 'question', 'answer'])], 201);
    }

    public function update(Request $request, Faq $faq): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:191'],
            'answer' => ['required', 'string'],
        ]);

        $faq->question = $validated['question'];
        $faq->answer = $validated['answer'];
        $faq->lastEditedBy()->associate($request->user());
        $faq->save();

        return response()->json(['data' => $faq->only(['id', 'question', 'answer'])]);
    }

    public function destroy(Faq $faq): JsonResponse
    {
        $faq->delete();

        return response()->json(['message' => 'FAQ deleted.']);
    }
}
