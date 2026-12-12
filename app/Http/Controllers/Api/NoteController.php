<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Note;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NoteController extends Controller
{
    
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            'category' => ['sometimes', 'nullable', 'string', 'max:50'],
            'is_pinned' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],

            'created_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'created_to' => [
                'sometimes',
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:created_from',
            ],

            'sort_by' => [
                'sometimes',
                'string',
                'in:created_at,updated_at,title',
            ],
            'sort_direction' => [
                'sometimes',
                'string',
                'in:asc,desc',
            ],
        ]);

        // Always restrict results to the authenticated user's notes.
        $query = $request->user()->notes();

        // Search note titles and content.
        $search = trim($filters['search'] ?? '');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%");
            });
        }

        // Filter by category.
        if (!empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        // Filter by pinned status.
        if (isset($filters['is_pinned'])) {
            $query->where('is_pinned', $filters['is_pinned']);
        }

        if (!empty($filters['created_from'])) {
            $query->where(
                'created_at',
                '>=',
                $filters['created_from'] . ' 00:00:00'
            );
        }

        if (!empty($filters['created_to'])) {
            $query->where(
                'created_at',
                '<',
                \Carbon\Carbon::parse($filters['created_to'])
                    ->addDay()
                    ->startOfDay()
            );
        }

        // Allow only explicitly approved sorting fields.
        $allowedSortFields = [
            'created_at',
            'updated_at',
            'title',
        ];

        $sortBy = $filters['sort_by'] ?? null;
        $sortDirection = $filters['sort_direction'] ?? 'desc';

        if ($sortBy && in_array($sortBy, $allowedSortFields, true)) {
            $query->orderBy($sortBy, $sortDirection)
                ->orderByDesc('id');
        } else {
            // Preserve the existing default ordering.
            $query->orderByDesc('is_pinned')
                ->orderByDesc('updated_at')
                ->orderByDesc('id');
        }

        // Default to 10 records, with a maximum of 50.
        $perPage = $filters['per_page'] ?? 10;

        $notes = $query
            ->paginate($perPage)
            ->withQueryString();

        return response()->json($notes);
    }


    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:120'],

            'content' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    $plainText = html_entity_decode(
                        strip_tags($value),
                        ENT_QUOTES | ENT_HTML5,
                        'UTF-8'
                    );

                    $plainText = trim($plainText);

                    $length = mb_strlen($plainText);

                    if ($length < 1) {
                        $fail('The note content must contain at least one character.');
                    }

                    if ($length > 5000) {
                        $fail('The note content may not exceed 5000 characters.');
                    }
                },
            ],

            'category' => ['sometimes', 'nullable', 'string', 'max:50'],

            'color' => [
                'sometimes',
                'required',
                'string',
                'regex:/^#[0-9A-Fa-f]{6}$/',
            ],
        ]);

        //$note = Note::create($validated);
        $note = $request->user()->notes()->create([
            ...$validated,
            'is_pinned' => false,
        ]);

        return response()->json([
            'message' => 'Note created successfully.',
            'data' => $note,
        ], 201);
    }

    public function show(Request $request, Note $note): JsonResponse
    {
        $note = $this->ownedNote($request, $note);

        return response()->json([
            'data' => $note,
        ]);
    }

    public function update(Request $request, Note $note): JsonResponse
    {
        $note = $this->ownedNote($request, $note);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:120'],

            'content' => [
                'sometimes',
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    $plainText = html_entity_decode(
                        strip_tags($value),
                        ENT_QUOTES | ENT_HTML5,
                        'UTF-8'
                    );

                    $plainText = trim($plainText);

                    $length = mb_strlen($plainText);

                    if ($length < 1) {
                        $fail('The note content must contain at least one character.');
                    }

                    if ($length > 5000) {
                        $fail('The note content may not exceed 5000 characters.');
                    }
                },
            ],

            'category' => ['sometimes', 'nullable', 'string', 'max:50'],

            'color' => [
                'sometimes',
                'required',
                'string',
                'regex:/^#[0-9A-Fa-f]{6}$/',
            ],

            // Phase 3: Concurrency Control - Version field for optimistic locking
            'version' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $clientVersion = $validated['version'] ?? null;
        if (isset($validated['version'])) {
            unset($validated['version']);  // Don't update version field directly
        }

        // Refresh note from database to get current version
        $note->refresh();

        // Check if version was provided and differs from current (optimistic locking)
        if ($clientVersion !== null && $note->version !== $clientVersion) {
            // Conflict detected: Someone else edited since user loaded the note
            // Attempt smart merge of changes
            $merged = $this->smartMerge(
                original: $note->getOriginal(),
                clientData: $validated,
                currentData: $note->getAttributes(),
                note: $note
            );

            $note->update($merged);
            $note->increment('version');
            $note->last_conflict = [
                'detected_at' => now()->toIso8601String(),
                'client_version' => $clientVersion,
                'server_version' => $note->version,
                'resolution' => 'auto_merge'
            ];
            $note->save();

            return response()->json([
                'status' => 'conflict_resolved',
                'message' => 'Your changes were merged with server updates',
                'data' => $note->fresh(),
            ], 409);
        }

        // No conflict: Safe to update
        $note->update($validated);
        $note->increment('version');
        $note->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Note updated successfully.',
            'data' => $note->fresh(),
        ]);
    }

    /**
     * Smart merge strategy for concurrent edits
     * 
     * When two versions conflict, merge at field level.
     * Since we don't have access to the common ancestor (what both clients loaded),
     * we use this strategy:
     * - If client didn't send the field: keep server version
     * - If client sent the field:
     *   - If it matches server version: no conflict, keep it
     *   - If it differs from server version: conflict
     *     - For content: merge intelligently  
     *     - For other fields: use client version (latest change wins)
     */
    private function smartMerge(array $original, array $clientData, array $currentData, Note $note): array
    {
        $merged = [];

        // Fields to merge
        $fields = ['title', 'content', 'category', 'color', 'is_pinned'];

        foreach ($fields as $field) {
            // Get values from client request and current DB state
            $clientVal = $clientData[$field] ?? null;
            $serverVal = $currentData[$field] ?? null;

            // Check if client sent an update for this field
            $clientSentUpdate = isset($clientData[$field]);

            if (!$clientSentUpdate) {
                // Client didn't send this field: keep current server value
                $merged[$field] = $serverVal;
            } else if ($clientVal === $serverVal) {
                // Client sent same value as server has now: no conflict
                $merged[$field] = $serverVal;
            } else if ($field === 'content') {
                // Content conflict: merge intelligently
                $originalVal = $original[$field] ?? $serverVal;
                $merged[$field] = $this->mergeContent($originalVal, $clientVal, $serverVal);
            } else {
                // Metadata conflict: use client version (latest change wins)
                $merged[$field] = $clientVal;
            }
        }

        return $merged;
    }

    /**
     * Merge content when both client and server made changes
     * 
     * Since we don't have the true common ancestor, we detect if both
     * are appending or modifying and attempt to combine them intelligently.
     */
    private function mergeContent(string $originalVal, string $clientContent, string $serverContent): string
    {
        // Case 1: Both are appending to the original (most common)
        if (strpos($serverContent, $originalVal) === 0 && strpos($clientContent, $originalVal) === 0) {
            // Both start with original: combine the additions
            $serverAddition = substr($serverContent, strlen($originalVal));
            $clientAddition = substr($clientContent, strlen($originalVal));
            
            $combined = trim($originalVal . $serverAddition . $clientAddition);
            return $combined;
        }

        // Case 2: One is appending and other is prepending
        if (strpos($serverContent, $originalVal) === 0 && strpos($clientContent, $originalVal) !== false) {
            // Server appends, client may prepend then append
            if (strpos($clientContent, $originalVal) > 0) {
                // Client prepended first
                $clientPrefix = substr($clientContent, 0, strpos($clientContent, $originalVal));
                $clientSuffix = substr($clientContent, strpos($clientContent, $originalVal) + strlen($originalVal));
                $serverSuffix = substr($serverContent, strlen($originalVal));
                
                return trim($clientPrefix . $originalVal . $serverSuffix . $clientSuffix);
            }
        }

        // Case 3: Client appending and server appending but to different base
        // Try to combine additions if both contain original content somewhere
        $serverContainsOriginal = strpos($serverContent, $originalVal) !== false;
        $clientContainsOriginal = strpos($clientContent, $originalVal) !== false;
        
        if ($serverContainsOriginal && $clientContainsOriginal) {
            $serverPos = strpos($serverContent, $originalVal);
            $clientPos = strpos($clientContent, $originalVal);
            
            if ($serverPos === 0) {
                // Server starts with original: append client's addition
                $clientSuffix = substr($clientContent, $clientPos + strlen($originalVal));
                return trim($serverContent . "\n" . $clientSuffix);
            } else if ($clientPos === 0) {
                // Client starts with original: append server's addition
                $serverSuffix = substr($serverContent, $serverPos + strlen($originalVal));
                return trim($clientContent . "\n" . $serverSuffix);
            }
        }

        // Case 4: Can't determine merge strategy
        // Append both with newline separator to preserve both
        return $serverContent . "\n" . $clientContent;
    }

    public function destroy(Request $request, Note $note)
    {
        $note = $this->ownedNote($request, $note);

        $note->delete();

        return response()->noContent();
    }

    public function pin(Request $request, Note $note): JsonResponse
    {
        $note = $this->ownedNote($request, $note);

        $validated = $request->validate([
            'is_pinned' => ['required', 'boolean'],
        ]);

        $note->update([
            'is_pinned' => $validated['is_pinned'],
        ]);

        return response()->json([
            'message' => 'Pin status updated successfully.',
            'data' => $note->fresh(),
        ]);
    }
    private function ownedNote(Request $request, Note $note): Note
    {
        return $request->user()
            ->notes()
            ->findOrFail($note->id);
    }

}
