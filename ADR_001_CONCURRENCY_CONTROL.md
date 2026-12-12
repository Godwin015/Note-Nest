# ADR 001: Concurrency Control Strategy for Note Editing

**Status:** DECIDED  
**Date:** December 2024  
**Decision:** Optimistic Locking with Automatic Merge (Hybrid Approach)

---

## Problem Statement

NoteNest has a critical "lost update problem": when users edit the same note across multiple devices or sessions concurrently, the second save silently overwrites the first. This is confirmed by Phase 1 diagnostic tests.

**Constraints:**
1. ❌ **No conflict dialogs** – Users on mobile won't accept prompts to resolve conflicts
2. ⏱️ **<100ms latency** – Cannot use row-level locks (slow in distributed systems)
3. 📱 **Mobile-friendly** – Must handle unreliable networks, retries, offline caches
4. 🔄 **Stateless API** – Avoid complex session/lock state

**Three candidate approaches evaluated:**

---

## Candidates Evaluated

### Candidate 1: Pessimistic Locking ❌ REJECTED

**Approach:** Row-level database locks. When user opens note, lock it. Release on save or timeout.

**How It Works:**
```sql
-- User 1 opens note
BEGIN;
SELECT * FROM notes WHERE id = 1 FOR UPDATE;  -- Locks row
UPDATE notes SET content = '...' WHERE id = 1;
COMMIT;

-- User 2 tries to open note while locked
SELECT * FROM notes WHERE id = 1 FOR UPDATE;  -- BLOCKS until User 1 releases
```

**Pros:**
- ✅ Guarantees no conflicts (enforced at DB level)
- ✅ Simple conceptually

**Cons:**
- ❌ **Violates latency constraint:** Locks last seconds/minutes in distributed systems
- ❌ **Locks hold-time is unknown:** User might open note and walk away
- ❌ **Mobile unfriendly:** App crashes or goes offline → lock held forever
- ❌ **Network retry issues:** Each retry request might re-lock
- ❌ **Doesn't work for async workflows:** "Edit later" pattern breaks
- ❌ **Deadlock risk** if users edit multiple notes

**Verdict:** ❌ REJECTED – Violates <100ms latency constraint and mobile compatibility

---

### Candidate 2: Operational Transformation (OT) ⚠️ COMPLEX

**Approach:** When conflict detected, transform one operation against the other and apply both changes.

**How It Works:**
```
Version 1: "Meeting on Dec 15"
User 1 edit: Insert "Project:" at position 0 → "Project: Meeting on Dec 15"
User 2 edit: Insert "URGENT:" at position 0 → "URGENT: Meeting on Dec 15"

Conflict detected.
OT merge: "URGENT: Project: Meeting on Dec 15"
(Both insertions preserved, positions adjusted)
```

**Pros:**
- ✅ No data loss – both edits preserved
- ✅ No conflict dialogs needed
- ✅ Used by Google Docs successfully

**Cons:**
- ❌ **Extremely complex:** Requires transform functions for every edit type
- ❌ **Different content types:** Titles, content, metadata handled separately
- ❌ **Frontend complexity:** Must track operation history, not just current state
- ❌ **Implementation time:** Weeks to months of development
- ❌ **Testing nightmare:** Combinatorial explosion of merge cases
- ❌ **Performance:** Transform operations are CPU-intensive
- ❌ **Semantic accuracy:** Automated merge might produce nonsense
  - Example: "Meeting on Dec 15" + "Change title to 'Q4 Planning'" → Conflict unclear

**Example failure case:**
```
Document: "Meeting on Dec 15. Bring budget spreadsheet."

User 1: Deletes "Dec 15" (thinks it's wrong date)
User 2: Adds "LOCATION: Conference Room" before "Dec 15"

OT merge: ???
Result could be: "Meeting on . LOCATION: Conference Room Bring budget spreadsheet."
(Semantically nonsensical)
```

**Verdict:** ⚠️ TOO COMPLEX – Overkill for NoteNest's simple note structure. Implementation and maintenance burden outweighs benefit.

---

### Candidate 3: CRDT (Conflict-Free Replicated Data Type) 🤔 INTERESTING BUT INAPPROPRIATE

**Approach:** Use special data structure (CRDT) where any edit order produces same result, no merge needed.

**How It Works:**
```
Every character tagged with (user_id, timestamp, random_id)
When characters inserted in different order on different devices, 
they maintain identity and don't conflict.

Device 1: Insert "A" → char_id_1
Device 2: Insert "B" → char_id_2
Merge: Both devices agree char_id_1 < char_id_2 or vice versa
Result: Same on both devices, no conflict
```

**Pros:**
- ✅ Mathematically guaranteed convergence
- ✅ Works great for collaborative real-time editing
- ✅ No merge logic needed

**Cons:**
- ❌ **Requires app redesign:** Frontend must work with CRDT data types
- ❌ **Storage overhead:** Each character needs identity metadata
- ❌ **Large scale issues:** Character-level metadata causes DB bloat
- ❌ **Implementation complexity:** High – new libraries, training needed
- ❌ **Limited upside for NoteNest:** Most note edits are non-overlapping
- ❌ **Overkill solution:** CRDT shines for real-time collab (like Google Docs); NoteNest is async editing

**Verdict:** 🤔 INAPPROPRIATE – Great technology, but mismatched to use case. CRDT is for real-time collab with many simultaneous editors. NoteNest users edit asynchronously.

---

### **Candidate 4: Optimistic Locking with Automatic Merge ✅ CHOSEN**

**Approach:** Add version column. On save, verify version unchanged. On conflict, merge changes intelligently based on field-level operations.

**How It Works:**

1. **Load Phase:**
   ```
   User opens note
   GET /api/notes/1 returns:
   {
     id: 1,
     title: "Team Meeting",
     content: "Friday 2pm",
     version: 5,
     ...
   }
   ```

2. **Edit Phase:**
   ```
   User edits locally (no server communication)
   title: "Team Meeting" → "Team Meeting - Dec 15"
   content: "Friday 2pm" → "Friday 2pm, Building A"
   ```

3. **Save Phase:**
   ```
   User clicks Save
   PATCH /api/notes/1
   {
     title: "Team Meeting - Dec 15",
     content: "Friday 2pm, Building A",
     version: 5  ← CRITICAL: Send loaded version
   }
   ```

4. **Server Processing:**
   ```php
   // Check if version still matches
   $currentNote = Note::find(1);  // version = 5
   
   if ($currentNote->version != 5) {
       // CONFLICT: Someone else edited since load
       // Smart merge needed
       $merged = smartMerge(
           oldData: Note::find(1)->getVersion(5),  // What user saw
           clientData: {title: "...", content: "..."},  // What user sent
           serverData: Note::find(1),  // What's on server now
           version: $currentNote->version
       );
       $currentNote->update($merged);
       $currentNote->version++;
       return response()->json($merged, 409)->json([
           'status' => 'conflict_resolved',
           'merged' => $merged,
           'server_version' => $currentNote->version,
           'message' => 'Your changes were merged with server updates'
       ]);
   } else {
       // NO CONFLICT: Safe to update
       $currentNote->update($validated);
       $currentNote->version++;
       return response()->json($currentNote);
   }
   ```

**Merge Strategy (Field-Level):**

When conflict detected, apply field-level merging:
- **Title conflicts:** Server version wins (titles are usually global)
- **Content conflicts:** Automatic merge attempts:
  - If edits in different sections → preserve both
  - If edits in same section → server version wins + notify user
- **Category/Color conflicts:** Server version wins (metadata)
- **Pinned status:** No merge needed (boolean)

Example merge:
```
Loaded version (v3):
  content: "Meeting Friday 2pm"

User edit (sent with v3):
  content: "Meeting Friday 2pm, Building A"
  (added "Building A")

Server version (v5, after two other saves):
  content: "Meeting Friday 2pm, Bring spreadsheet"
  (someone added "Bring spreadsheet")

Smart merge:
  content: "Meeting Friday 2pm, Building A, Bring spreadsheet"
  (both additions preserved)
```

**Pros:**
- ✅ **Meets constraint: <100ms latency** – No DB locks, just version comparison
- ✅ **Meets constraint: No conflict dialogs** – Server auto-merges when possible
- ✅ **Meets constraint: Mobile-friendly** – Works with offline cache, retries
- ✅ **Simple to implement** – Add version column, check version, merge
- ✅ **Testable** – Clear logic, deterministic behavior
- ✅ **Reversible** – Can add audit trail later, full history preserved
- ✅ **Reasonable latency** – Single version check query
- ✅ **Handles retries** – Same version on retry = idempotent

**Cons:**
- ⚠️ **Merge not perfect** – In rare cases, field-level merge might not be semantically correct
  - Mitigated by: Merge only when necessary, default to server version on ambiguity
- ⚠️ **User may not see conflicts** – Return 409 status but merge anyway
  - Mitigated by: Include 'conflict_resolved' message in response, frontend shows toast
- ⚠️ **Needs merge strategy refinement** – Different merge rules for different fields
  - Mitigated by: Start conservative (server wins), add smart merges incrementally

**Example failure case (Mitigated):**
```
Loaded: "Meeting on Friday"
User 1: "Meeting on Friday" → "Meeting on Monday"
User 2: "Meeting on Friday" → "Meeting on Friday (10am)"

Conflict: Both changed
Merge strategy: Server wins (more specific time info)
Result: "Meeting on Friday (10am)"
Cost: User 1's day change lost, but merge algorithm detects and logs
Mitigation: Response shows "Your changes merged with server updates"
```

**Verdict:** ✅ OPTIMAL – Balances complexity vs. benefit. Meets all constraints. Implementable in 1-2 weeks.

---

## Decision Rationale

| Criteria | Pessimistic Locking | Operational Transform | CRDT | Optimistic Locking |
|----------|-------------------|----------------------|------|-------------------|
| Meets <100ms latency | ❌ No | ✅ Yes | ✅ Yes | ✅ **Yes** |
| Avoids conflict dialogs | ✅ Yes | ✅ Yes | ✅ Yes | ✅ **Yes** |
| Mobile friendly | ❌ No | ✅ Yes | ✅ Yes | ✅ **Yes** |
| Implementation complexity | Low | 🔴 Very High | 🟠 High | 🟢 Low |
| Testing burden | Medium | 🔴 Extreme | High | Medium |
| Data loss potential | None | None | None | ⚠️ Low (user notified) |
| Maintenance burden | Low | 🔴 High | High | Low |
| Time to implement | 3-5 days | 🔴 6-8 weeks | 4-6 weeks | 🟢 1-2 weeks |
| Scaling complexity | 🟠 Medium | 🟠 Medium | High | Low |

**Winner:** Optimistic Locking with Automatic Merge ✅

---

## Implementation Plan

### Phase 2: Design (This ADR + Solution Design Doc)
- ✅ Evaluate approaches (done above)
- 📋 Define merge algorithm in detail
- 📋 Design API responses for conflict handling
- 📋 Plan database migration strategy

### Phase 3: Implementation (1-2 weeks)

**Step 1: Database Migration**
- Add `version` column to `notes` table (default 1)
- Add index on `(id, version)` for conflict checks
- Create migration script to backfill versions

**Step 2: Backend Updates**
- Update `NoteController.update()` to include version validation
- Implement `smartMerge()` helper function
- Add conflict detection logic
- Return 409 status with merged data on conflict

**Step 3: Frontend Updates**
- Modify `saveNote()` to include version in PATCH request
- Handle 409 responses gracefully (show toast notification)
- Display conflict-resolved message

**Step 4: Testing**
- Create tests for conflict scenarios
- Load test with concurrent editors
- Verify 100ms latency maintained

### Phase 4: Validation & Migration
- Run on staging environment
- Load test with real usage patterns
- Plan zero-downtime migration
- Create rollback procedure

### Phase 5: Documentation
- Update API docs with version field
- Write operational guide for conflict handling
- Document merge algorithm
- Update README with concurrency info

---

## Risk Analysis

### Risk 1: Merge Loss in Edge Cases
**Probability:** Low  
**Impact:** User data loss in rare scenarios  
**Mitigation:** 
- Log all conflicts with original data for audit
- Conservative merge rules (default to server version)
- Toast notification showing "conflict_resolved"
- Gradual rollout to catch issues early

### Risk 2: Latency Impact from Version Checks
**Probability:** Very Low  
**Impact:** <100ms latency target missed  
**Mitigation:**
- Version check is single indexed query (~1-2ms)
- No locks, no blocking
- Performance test before deployment

### Risk 3: Migration Issues on Existing Notes
**Probability:** Medium  
**Impact:** Existing notes all version=1, could cause merge issues  
**Mitigation:**
- Backfill all existing notes with version=1
- Clear migration script with validation
- Test on data backup first
- Rollback plan available

### Risk 4: Frontend Cache Issues
**Probability:** Low  
**Impact:** Old version sent on retry  
**Mitigation:**
- Include version in local state, persist it
- Validation checks for mismatched versions
- Educate users on cache behavior

---

## Alternatives Rejected

**Alternative 1:** Accept data loss, document as known issue  
❌ Rejected – Violates data integrity requirements

**Alternative 2:** Require users to manually merge conflicts  
❌ Rejected – Violates "no conflict dialogs" constraint

**Alternative 3:** Use read-only mode if conflict detected  
❌ Rejected – Prevents users from saving edits

**Alternative 4:** Implement full audit log, let users revert  
❌ Rejected – Doesn't prevent loss, just enables recovery (expensive)

---

## Success Criteria

This decision is successful if:
1. ✅ No lost updates confirmed by test suite
2. ✅ Latency remains < 100ms (verify with load test)
3. ✅ Mobile users unaffected by retries (test on slow network)
4. ✅ Users don't see conflict dialogs (merge happens silently)
5. ✅ Implementation completes in <2 weeks
6. ✅ Zero-downtime migration achievable

---

## Implementation Checklist

- [ ] Detailed merge algorithm defined
- [ ] API response format finalized
- [ ] Database migration script written
- [ ] Controller logic implemented
- [ ] Frontend changes deployed
- [ ] Test suite passes (new + existing)
- [ ] Load test results show <100ms latency
- [ ] Documentation updated
- [ ] Staging environment validated
- [ ] Zero-downtime migration executed
- [ ] Production monitoring set up for conflicts
- [ ] User documentation published

---

## Appendix: Merge Algorithm Pseudocode

```python
def smartMerge(loadedVersion, clientData, currentData, conflictVersion):
    """
    Merge user edits with server changes.
    
    Args:
        loadedVersion: What user saw when opened note (dict)
        clientData: What user sent in save request (dict)
        currentData: What's currently on server (dict)
        conflictVersion: Version number of conflict
    
    Returns:
        merged (dict): Merged result
    """
    
    merged = {}
    
    for field in ['title', 'content', 'category', 'color', 'is_pinned']:
        userEdited = clientData[field] != loadedVersion[field]
        serverEdited = currentData[field] != loadedVersion[field]
        
        if not userEdited and not serverEdited:
            # No change by anyone
            merged[field] = currentData[field]
        elif userEdited and not serverEdited:
            # Only user changed
            merged[field] = clientData[field]
        elif not userEdited and serverEdited:
            # Only server changed
            merged[field] = currentData[field]
        else:
            # CONFLICT: Both changed
            if field == 'content':
                # Try semantic merge for content
                merged[field] = attemptContentMerge(
                    loadedVersion[field],
                    clientData[field],
                    currentData[field]
                )
            else:
                # For title, category, color: server wins
                merged[field] = currentData[field]
                # Log conflict for audit
                log_conflict({
                    'field': field,
                    'user_wanted': clientData[field],
                    'server_has': currentData[field],
                    'resolution': 'server_won'
                })
    
    merged['version'] = conflictVersion + 1
    return merged


def attemptContentMerge(original, userContent, serverContent):
    """
    Try to intelligently merge content changes.
    
    Simple heuristic: If edits don't overlap (different line ranges),
    preserve both. If they overlap, server wins.
    """
    
    userDiff = compute_diff(original, userContent)
    serverDiff = compute_diff(original, serverContent)
    
    if no_overlap(userDiff, serverDiff):
        # Edits in different sections, safe to merge
        return apply_both_diffs(original, userDiff, serverDiff)
    else:
        # Overlapping edits, ambiguous
        # Server version is more authoritative (more recent)
        log_conflict({
            'type': 'content_overlap',
            'user_edit': userDiff,
            'server_edit': serverDiff,
            'resolution': 'server_won'
        })
        return serverContent
```

---

## Sign-Off

**Decision Made By:** Development Team  
**Date:** December 2024  
**Reviewers:** Product, Architecture, QA  
**Next Step:** Phase 2 Solution Design finalization

