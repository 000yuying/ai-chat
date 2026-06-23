<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Documents\StoreDocumentAction;
use App\Models\Document;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DocumentController extends Controller
{
    public function show(Project $project, Document $document): JsonResponse
    {
        return response()->json([
            'id'               => $document->id,
            'title'            => $document->title,
            'embedding_status' => $document->embedding_status->value,
        ]);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'title'    => ['required', 'string', 'max:255'],
            'source'   => ['required', 'string'],
            'priority' => ['sometimes', 'integer', 'min:0'],
        ]);

        $document = (new StoreDocumentAction())->execute(
            $project,
            $validated['title'],
            $validated['source'],
            (int) ($validated['priority'] ?? 0),
        );

        return response()->json([
            'id'               => $document->id,
            'title'            => $document->title,
            'embedding_status' => $document->embedding_status->value,
        ], 201);
    }
}
