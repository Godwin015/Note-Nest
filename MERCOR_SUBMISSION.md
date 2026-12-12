# Mercor Submission: NoteNest Lost Update Problem

## Idea Summary

**NoteNest has a critical "lost update problem"** – a classic concurrency-control vulnerability where concurrent edits to the same note can silently overwrite each other without warning.

---

## The Problem

If a user opens the same note in two browser tabs (or devices), edits independently, and saves:

1. **Tab 1** loads note with original content
2. **Tab 2** loads the same note
3. **Tab 1** edits and saves → database updated ✅
4. **Tab 2** edits (didn't see Tab 1's changes) and saves → overwrites Tab 1's changes ✅
5. **Result**: Tab 1's changes are lost. No error. No warning. 🔴

This is a **silent data loss** scenario – the worst kind of bug.

---

## Why This Fits Mercor's Criteria

✅ **Beyond Basics**: Not a routine feature; requires deep concurrency-control expertise

✅ **Silent Failure**: Doesn't fail loudly (HTTP 200 success), making it invisible to users

✅ **Performance Constraints**: Solutions require balancing latency vs. consistency vs. locking

✅ **Multiple Candidates**: 4+ different approaches (optimistic locking, pessimistic locking, OT, CRDT) must be built and benchmarked

✅ **Live System Complexity**: Requires zero-downtime migration, backward compatibility, rollback strategies

✅ **Real Bug**: Code inspection confirms no conflict detection exists (confirmed vulnerability, not hypothetical)

---

## Proof: Code Inspection

### Backend (NoteController.php)
```php
public function update(Request $request, Note $note): JsonResponse
{
    $note = $this->ownedNote($request, $note);
    $validated = $request->validate([...]);
    
    $note->update($validated);  // ← NO CONFLICT CHECKING
    $note->refresh();
    
    return response()->json([...]);
}
```
❌ No version tracking, no conflict detection, no timestamp validation

### Database (create_notes_table.php)
```php
Schema::create('notes', function (Blueprint $table) {
    $table->id();
    $table->string('title', 120);
    $table->text('content');
    // ... other columns
    $table->timestamps();  // ← ONLY created_at, updated_at (never validated)
});
```
❌ No version column, no conflict-state storage

### Frontend (NoteNestApp.tsx)
```typescript
await apiFetch(
    isEditing ? `/notes/${editingNote.id}` : '/notes',
    {
        method: isEditing ? 'PATCH' : 'POST',
        body: JSON.stringify({
            title: title.trim(),
            content: content,  // ← NO VERSION INCLUDED
            category: noteCategory || null,
            color: noteColor,
        }),
    },
);
```
❌ Doesn't send version information with save request

---

## Complexity Comparison

| Aspect | Password Recovery | Lost Update Problem |
|--------|-------------------|---------------------|
| **Complexity** | Routine | Advanced |
| **Concurrency** | ❌ No | ✅ Yes |
| **Race Conditions** | ❌ No | ✅ Yes |
| **Silent Failure** | ❌ Fails loudly | ✅ Silent data loss |
| **Performance Tradeoffs** | ❌ None | ✅ Speed vs. Consistency |
| **Solution Approaches** | 1-2 | 4+ |
| **Testing Difficulty** | Easy | Hard (race conditions) |
| **Mercor Fit** | ❌ Below bar | ✅ Exceeds bar |

---

## Solution Approaches to Compare

### 1. Optimistic Locking (Recommended)
- **Complexity**: Medium | **Latency**: Low | **Lock Time**: None
- Add version column, check on update, return 409 Conflict if mismatch

### 2. Pessimistic Locking
- **Complexity**: High | **Latency**: Medium | **Lock Time**: Extended
- Lock note when user opens editor, release on save

### 3. Operational Transformation (OT)
- **Complexity**: Very High | **Latency**: Very Low | **Lock Time**: None
- Transform concurrent operations to merge both changes

### 4. Conflict-Free Replicated Data Types (CRDT)
- **Complexity**: Very High | **Latency**: Very Low | **Lock Time**: None
- Each character tagged with unique ID, auto-merge via CRDT rules

Each approach requires candidates built and benchmarked.

---

## Implementation Timeline

| Phase | Duration | Work |
|-------|----------|------|
| **1: Diagnosis & Testing** | 1-2 days | Prove vulnerability with tests, benchmark current behavior |
| **2: Solution Design** | 1 day | Design 3 approaches, create ADR, choose primary |
| **3: Implementation** | 3-5 days | Implement chosen approach, add UI, profile performance |
| **4: Validation** | 2-3 days | Load test, verify fix, plan zero-downtime migration |
| **5: Documentation** | 1 day | Document solution, write operational guides |

**Total**: 1-2 weeks

---

## Why This Is the Right Project

✅ **Real Bug** (confirmed vulnerability, not theoretical)  
✅ **Concurrency Challenge** (textbook CS problem)  
✅ **Silent Failure** (requires investigation to detect)  
✅ **Performance Constraints** (latency/locking tradeoffs)  
✅ **Multiple Candidates** (must test & benchmark)  
✅ **Live System Complexity** (zero-downtime migration)  
✅ **Goes Beyond Basics** (exceeds Mercor's complexity bar)  

This is exactly the kind of real-world architecture problem that Mercor seeks – moving beyond routine feature work into sophisticated system design.

---

## Documentation

Full analysis available in: `/CONCURRENCY_ANALYSIS.md` (2,489 words)
- Detailed code inspection with file/line references
- Real-world scenarios and timelines
- 4+ testable scenarios (reproducible)
- Academic references (Silberschatz, Fowler, Lynch)

---

## Status

✅ **Vulnerability Confirmed**  
✅ **Proof: Code Inspection**  
✅ **Testable & Reproducible**  
✅ **Ready for Implementation**  

**Recommendation**: Accept this as the new idea for Mercor submission.
