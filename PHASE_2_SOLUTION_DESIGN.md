# Phase 2: Solution Design – Complete

**Status:** ✅ COMPLETE  
**Date:** December 2024  

## Overview

Based on Phase 1 diagnostic findings, we have chosen **Optimistic Locking with Automatic Field-Level Merge** as the solution to the lost update problem.

This document defines:
1. API changes needed
2. Database schema updates
3. Frontend implementation details
4. Merge algorithm specifics
5. Migration strategy
6. Risk mitigation

---

## Solution: Optimistic Locking + Smart Merge

### Core Principle
Add a `version` column to track edit counts. On save:
- Verify version hasn't changed since user loaded note
- If changed: auto-merge changes at field level
- If not changed: safe to update

### Why This Approach
✅ Meets <100ms latency constraint (no locks)  
✅ Avoids conflict dialogs (auto-merge)  
✅ Mobile-friendly (works with retries, offline cache)  
✅ Simple to implement (1-2 weeks)  
✅ Reversible (full history available)  

---

## 1. Database Changes

### New Migration
File: `database/migrations/YYYY_MM_DD_XXXXXX_add_version_to_notes_table.php`

```php
Schema::table('notes', function (Blueprint $table) {
    // Add version column for optimistic locking
    $table->unsignedInteger('version')->default(1)->after('is_pinned');
    
    // Add conflict tracking for audit
    $table->json('last_conflict')->nullable()->after('version');
    
    // Index for efficient conflict checks
    $table->index(['id', 'version']);
    
    // Index for conflict audit queries
    $table->index(['user_id', 'created_at']);
});
```

### Schema Result
```
notes table:
├── id (PK)
├── user_id (FK)
├── title
├── content
├── category
├── color
├── is_pinned
├── version (NEW) ← Edit count
├── last_conflict (NEW) ← Audit log
├── created_at
├── updated_at
└── Indexes:
    ├── (id, version)
    └── (user_id, created_at)
```

---

## 2. API Changes

### GET /api/notes/{id} Response (Already correct, no change needed)
```json
{
  "id": 1,
  "user_id": 42,
  "title": "Team Meeting",
  "content": "Friday 2pm, Building A",
  "category": "work",
  "color": "#FFFFFF",
  "is_pinned": false,
  "version": 5,
  "last_conflict": null,
  "created_at": "2024-12-01T09:00:00Z",
  "updated_at": "2024-12-12T14:30:00Z"
}
```

### PATCH /api/notes/{id} Request (UPDATE: Include version)
```json
{
  "title": "Team Meeting",
  "content": "Friday 2pm, Building A, Bring budget",
  "category": "work",
  "color": "#FFFFFF",
  "version": 5
}
```

### PATCH /api/notes/{id} Response – No Conflict (200)
```json
{
  "status": "success",
  "data": {
    "id": 1,
    "title": "Team Meeting",
    "content": "Friday 2pm, Building A, Bring budget",
    "version": 6,
    "last_conflict": null
  }
}
```

### PATCH /api/notes/{id} Response – Conflict Detected (409)
```json
{
  "status": "conflict_resolved",
  "message": "Your changes were merged with server updates",
  "data": {
    "id": 1,
    "title": "Team Meeting",
    "content": "Friday 2pm, Building A, Bring budget, Conference Room",
    "version": 7,
    "last_conflict": {
      "field": "content",
      "user_sent": "Friday 2pm, Building A, Bring budget",
      "server_had": "Friday 2pm, Building A, Conference Room",
      "merged": "Friday 2pm, Building A, Bring budget, Conference Room",
      "resolution": "auto_merge_attempted"
    }
  }
}
```

### Error Responses
```json
// Invalid version (too old, user is behind)
{
  "status": "error",
  "code": "VERSION_MISMATCH",
  "message": "Note has been updated since you loaded it. Please refresh and try again.",
  "current_version": 10
}

// User is not authorized
{
  "status": "error",
  "code": "UNAUTHORIZED",
  "message": "You do not have permission to edit this note."
}

// Note not found
{
  "status": "error",
  "code": "NOT_FOUND",
  "message": "Note not found."
}
```

---

## 3. Backend Implementation

### NoteController.php Updates

**Current (vulnerable):**
```php
public function update(Request $request, Note $note)
{
    $validated = $request->validate([...]);
    $note->update($validated);  // ❌ No version check!
    return response()->json($note);
}
```

**New (safe):**
```php
public function update(Request $request, Note $note)
{
    $this->authorize('update', $note);
    
    $validated = $request->validate([
        'title' => 'required|string|max:255',
        'content' => 'required|string',
        'category' => 'nullable|string',
        'color' => 'nullable|string',
        'version' => 'required|integer',  // ← NEW
    ]);

    $clientVersion = $validated['version'];
    unset($validated['version']);  // Don't update version field directly

    // Check if note version matches client version
    if ($note->version !== $clientVersion) {
        // Conflict: Try to auto-merge
        $merged = $this->smartMerge(
            original: $note->getVersion($clientVersion),
            clientData: $validated,
            currentData: $note->getAttributes(),
            conflictVersion: $note->version
        );
        
        $note->update($merged);
        $note->increment('version');
        $note->last_conflict = [
            'detected_at' => now(),
            'server_version' => $note->version,
            'resolution' => 'auto_merge'
        ];
        $note->save();
        
        return response()->json([
            'status' => 'conflict_resolved',
            'message' => 'Your changes were merged with server updates',
            'data' => $note,
        ], 409);
    }

    // No conflict: Safe to update
    $note->update($validated);
    $note->increment('version');
    $note->save();
    
    return response()->json([
        'status' => 'success',
        'data' => $note,
    ], 200);
}

private function smartMerge($original, $clientData, $currentData, $conflictVersion)
{
    // See merge algorithm section below
    $merged = [];
    
    foreach (['title', 'content', 'category', 'color', 'is_pinned'] as $field) {
        $userEdited = $clientData[$field] !== $original[$field];
        $serverEdited = $currentData[$field] !== $original[$field];
        
        if (!$userEdited && !$serverEdited) {
            $merged[$field] = $currentData[$field];
        } elseif ($userEdited && !$serverEdited) {
            $merged[$field] = $clientData[$field];
        } elseif (!$userEdited && $serverEdited) {
            $merged[$field] = $currentData[$field];
        } else {
            // Both changed: conflict
            if ($field === 'content') {
                $merged[$field] = $this->mergeContent(
                    $original[$field],
                    $clientData[$field],
                    $currentData[$field]
                );
            } else {
                // Title, category, color: server wins
                $merged[$field] = $currentData[$field];
            }
        }
    }
    
    return $merged;
}

private function mergeContent($original, $userContent, $serverContent)
{
    // Attempt to merge content if edits don't overlap
    $userLines = explode("\n", $userContent);
    $serverLines = explode("\n", $serverContent);
    $originalLines = explode("\n", $original);
    
    // Simple heuristic: if edits in different line ranges, merge them
    if ($this->editsNonOverlapping($userLines, $serverLines, $originalLines)) {
        return $this->mergeLines($originalLines, $userLines, $serverLines);
    }
    
    // Overlapping edits: server wins
    return $serverContent;
}

private function editsNonOverlapping($user, $server, $original)
{
    // Find line ranges that changed
    $userRange = $this->findChangedRange($original, $user);
    $serverRange = $this->findChangedRange($original, $server);
    
    // Check if ranges overlap
    return !($userRange['end'] >= $serverRange['start'] && 
             $serverRange['end'] >= $userRange['start']);
}
```

---

## 4. Frontend Implementation

### NoteNestApp.tsx Updates

**Current (doesn't send version):**
```typescript
const saveNote = async (note: Note) => {
    const response = await fetch(`/api/notes/${note.id}`, {
        method: 'PATCH',
        body: JSON.stringify({
            title: note.title,
            content: note.content,
            // ❌ Missing: version
        }),
    });
};
```

**New (sends version):**
```typescript
const saveNote = async (note: Note) => {
    try {
        const response = await fetch(`/api/notes/${note.id}`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                title: note.title,
                content: note.content,
                category: note.category,
                color: note.color,
                version: note.version,  // ← NEW
            }),
        });

        if (response.status === 200) {
            // Success: no conflict
            const data = await response.json();
            setNote({
                ...note,
                ...data.data,
                version: data.data.version,  // Update local version
            });
            showToast('Note saved successfully', 'success');
        } else if (response.status === 409) {
            // Conflict: auto-merged by server
            const data = await response.json();
            setNote({
                ...note,
                ...data.data,
                version: data.data.version,  // Update to new version
            });
            showToast(
                'Note updated: Your changes were merged with server updates',
                'info'
            );
        } else {
            // Error
            const error = await response.json();
            showToast(`Error: ${error.message}`, 'error');
        }
    } catch (error) {
        showToast(`Failed to save note: ${error.message}`, 'error');
    }
};

// Update note load to capture version
const loadNote = async (noteId: number) => {
    const response = await fetch(`/api/notes/${noteId}`);
    const data = await response.json();
    setNote({
        ...data,
        version: data.version,  // ← Capture version on load
    });
};
```

---

## 5. Merge Algorithm Details

### Scenario Examples

**Scenario 1: Non-conflicting edits (merge succeeds)**
```
Original: "Meeting Friday 2pm"
User edit: "Meeting Friday 2pm, Building A"
  → Changed line range 1-1
Server changed: "Meeting Friday 2pm, Bring budget"
  → Changed line range 1-1 (same range!)
  
Conflict! Both edited line 1. Server wins.
Result: "Meeting Friday 2pm, Bring budget"
```

**Scenario 2: Edits in different sections (merge succeeds)**
```
Original: 
  Line 1: "Meeting Friday 2pm"
  Line 2: "Attendees: John, Jane"

User edit:
  Line 1: "Meeting Friday 2pm, Building A"  ← Changed line 1
  Line 2: "Attendees: John, Jane"

Server changed:
  Line 1: "Meeting Friday 2pm"
  Line 2: "Attendees: John, Jane, Bob"      ← Changed line 2

Edits in different ranges! No overlap.
Result:
  Line 1: "Meeting Friday 2pm, Building A"  (user edit)
  Line 2: "Attendees: John, Jane, Bob"      (server edit)
```

---

## 6. Testing Plan

### Unit Tests
- [ ] Version increment on save
- [ ] Version comparison logic
- [ ] smartMerge() function with all scenarios
- [ ] mergeContent() line detection

### Integration Tests
- [ ] Concurrent saves return 409
- [ ] Auto-merge data appears in result
- [ ] Mobile retry with version handled
- [ ] Stale version rejected appropriately

### Load Tests
- [ ] 100 concurrent editors on same note
- [ ] Verify latency < 100ms
- [ ] Database indexes performing
- [ ] No deadlocks or connection issues

---

## 7. Migration Strategy

### Pre-Migration
1. Add version column with default=1
2. Backfill all existing notes with version=1
3. Create indexes
4. Test on staging with real data

### During Migration
1. Zero-downtime: Version column is nullable initially
2. Code deployed: Check for version, default to 1 if missing
3. Migration runs: Backfills all notes
4. Version column becomes NOT NULL

### Post-Migration
1. Verify all notes have version ≥ 1
2. Monitor for conflicts in production
3. Collect metrics on merge success rate

---

## 8. Monitoring & Observability

### Metrics to Track
- Save attempts per minute
- Conflict rate (% of saves with version mismatch)
- Merge success rate (% of conflicts auto-merged)
- Latency per save (target: <100ms)
- Failed merges (overlapping edits)

### Logging
- Log all conflicts with:
  - User ID
  - Note ID
  - Original version
  - Current version
  - Fields changed
  - Merge result

### Alerts
- Alert if conflict rate > 5% (indicates high concurrent editing)
- Alert if merge failure rate > 10% (indicates merge algorithm issues)
- Alert if save latency > 500ms (indicates DB performance issue)

---

## 9. Rollback Plan

### If Critical Issue Found
1. Revert code changes (remove version validation)
2. Keep version column in DB (data not lost)
3. API defaults to ignoring version field
4. Users revert to unprotected saves until fix deployed

### If Data Corruption Found
1. Stop deployments
2. Restore from backup
3. Investigate root cause
4. Retest before redeployment

---

## Implementation Checklist

- [ ] ADR approved by team
- [ ] Database migration script finalized
- [ ] Backend implementation complete
- [ ] Frontend implementation complete
- [ ] Unit tests passing
- [ ] Integration tests passing
- [ ] Load test: <100ms latency verified
- [ ] Staging environment tests complete
- [ ] Documentation updated
- [ ] Team trained on new behavior
- [ ] Zero-downtime migration plan reviewed
- [ ] Rollback plan documented
- [ ] Go/No-go decision for production

---

**Next Phase:** Phase 3: Implementation  
**Estimated Duration:** 1-2 weeks  
**Owner:** Development Team

