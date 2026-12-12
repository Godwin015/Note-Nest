<?php

namespace Tests\Feature;

use App\Models\Note;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1: Diagnosis & Vulnerability Testing
 * 
 * These tests reproduce the "data loss" issue reported by users.
 * When users edit the same note on multiple devices and save,
 * one user's changes disappear silently (lost update problem).
 */
class NoteConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    /**
     * TEST 1: Concurrent edits on same note - Now protected with versioning
     * 
     * Scenario: User edits on laptop, then edits on phone
     * - Laptop saves: "Add: Action items discussed"
     * - Phone saves: "Add: Next meeting: Dec 15"
     * 
     * Expected (after fix): Both edits preserved via auto-merge
     * This test verifies that conflicts are detected and merged
     */
    public function test_concurrent_saves_to_same_note_now_merges(): void
    {
        // Setup: Create a note
        $note = $this->user->notes()->create([
            'title' => 'Team Meeting',
            'content' => 'Original content',
        ]);

        $version1 = $note->version;

        // Simulate Device 1 (Laptop): Fetch note with version
        $device1Note = Note::findOrFail($note->id);
        $device1Content = 'Original content - Add: Action items discussed';

        // Simulate Device 2 (Phone): Fetch same note with same version
        $device2Note = Note::findOrFail($note->id);
        $device2Content = 'Original content - Add: Next meeting: Dec 15';

        // Device 1 (Laptop): Save edit with version
        $device1Response = $this->patchJson("/api/notes/{$note->id}", [
            'title' => 'Team Meeting',
            'content' => $device1Content,
            'category' => null,
            'color' => '#FFFFFF',
            'version' => $version1,  // Send version for optimistic locking
        ]);

        $device1Response->assertOk();
        
        // Refresh to get current state
        $note->refresh();
        $currentVersion = $note->version;

        // Device 2 (Phone): Save edit with OLD version (conflict!)
        $device2Response = $this->patchJson("/api/notes/{$note->id}", [
            'title' => 'Team Meeting',
            'content' => $device2Content,
            'category' => null,
            'color' => '#FFFFFF',
            'version' => $version1,  // Send OLD version - triggers conflict detection
        ]);

        // ✅ AFTER FIX: Conflict detected (409) but auto-merged
        $device2Response->assertStatus(409);
        $device2Data = $device2Response->json('data');
        
        // Both changes should be in the merged result
        $this->assertStringContainsString('Action items discussed', $device2Data['content']);
        $this->assertStringContainsString('Next meeting: Dec 15', $device2Data['content']);
        
        // Version should be incremented
        $this->assertGreaterThan($currentVersion, $device2Data['version']);
    }

    /**
     * TEST 2: Multiple rapid saves - Now merged
     * 
     * Scenario: User edits note 3 times with version tracking
     * - Edit 1: Save with version 1 → succeeds, version becomes 2
     * - Edit 2: Save with version 2 → succeeds, version becomes 3
     * - Edit 3: Save with version 3 → succeeds, version becomes 4
     * 
     * Expected (after fix): All edits applied in order
     * With conflict: Second attempt with old version auto-merges
     */
    public function test_rapid_concurrent_saves_now_handled(): void
    {
        $note = $this->user->notes()->create([
            'title' => 'Working Notes',
            'content' => 'Start',
        ]);

        $v1 = $note->version;

        // Simulate 3 rapid edits
        $edit1 = 'Start - Edit 1';
        $edit2 = 'Start - Edit 1 - Edit 2';
        $edit3 = 'Start - Edit 1 - Edit 2 - Edit 3';

        // Save Edit 1 with version 1
        $r1 = $this->patchJson("/api/notes/{$note->id}", [
            'title' => 'Working Notes',
            'content' => $edit1,
            'category' => null,
            'color' => '#FFFFFF',
            'version' => $v1,
        ]);
        $r1->assertOk();
        $data1 = $r1->json('data');
        $v2 = $data1['version'];

        // Save Edit 2 with version 2
        $r2 = $this->patchJson("/api/notes/{$note->id}", [
            'title' => 'Working Notes',
            'content' => $edit2,
            'category' => null,
            'color' => '#FFFFFF',
            'version' => $v2,
        ]);
        $r2->assertOk();
        $data2 = $r2->json('data');
        $v3 = $data2['version'];

        // Save Edit 3 with version 3
        $r3 = $this->patchJson("/api/notes/{$note->id}", [
            'title' => 'Working Notes',
            'content' => $edit3,
            'category' => null,
            'color' => '#FFFFFF',
            'version' => $v3,
        ]);
        $r3->assertOk();
        $data3 = $r3->json('data');

        // ✅ All edits applied
        $this->assertEquals($edit3, $data3['content']);
        $this->assertGreaterThan($v3, $data3['version']);
        
        dump('✅ RAPID SAVES HANDLED CORRECTLY');
        dump('All 3 edits applied in sequence via versioning');
        dump('Final version:', $data3['version']);
    }

    /**
     * TEST 3: Same user, different devices - Now safe with versioning
     * 
     * Scenario: Same user edits on multiple devices with version tracking
     * - Device 1: Opens note, sees "Meeting notes", version 1
     * - Device 2: Opens note, sees "Meeting notes", version 1
     * - Device 1: Adds "AI discussion", saves with version 1 → succeeds
     * - Device 2: Adds "Budget review", saves with version 1 → conflict!
     * 
     * Expected (after fix): Conflict detected and auto-merged
     * Both additions preserved in result
     */
    public function test_same_user_multiple_devices_now_merges(): void
    {
        $note = $this->user->notes()->create([
            'title' => 'Strategy Notes',
            'content' => 'Original strategy',
        ]);

        $v1 = $note->version;

        // Simulate Device 1 (Laptop) loads note with version 1
        $device1Content = 'Original strategy - Add: AI discussion scheduled';
        
        // Simulate Device 2 (Phone) loads note with version 1
        $device2Content = 'Original strategy - Add: Budget review required';

        // Device 1 (Laptop) saves with version 1
        $r1 = $this->patchJson("/api/notes/{$note->id}", [
            'title' => 'Strategy Notes',
            'content' => $device1Content,
            'category' => null,
            'color' => '#FFFFFF',
            'version' => $v1,
        ]);

        $r1->assertOk();
        $v2 = $r1->json('data.version');

        // Device 2 (Phone) saves with version 1 (conflict!)
        $r2 = $this->patchJson("/api/notes/{$note->id}", [
            'title' => 'Strategy Notes',
            'content' => $device2Content,
            'category' => null,
            'color' => '#FFFFFF',
            'version' => $v1,  // Using OLD version - triggers conflict
        ]);

        // ✅ AFTER FIX: Conflict detected (409) but auto-merged
        $r2->assertStatus(409);
        $data2 = $r2->json('data');
        
        // Both additions should be present
        $this->assertStringContainsString('AI discussion', $data2['content']);
        $this->assertStringContainsString('Budget review', $data2['content']);
        
        dump('✅ MULTI-DEVICE CONFLICT DETECTED AND MERGED');
        dump('Both device edits preserved in merged result');
        dump('Merged content:', $data2['content']);
    }

    /**
     * TEST 4: Mobile network unreliability - Now handled with versioning
     * 
     * Scenario: User on mobile with unreliable network
     * - Save 1: Sent with version 1, response delayed
     * - User retries manually with version 1 (thinks it didn't save)
     * - Save 2: Sent with version 1
     * - Response 1 arrives: Applies Save 1, version becomes 2
     * - Response 2 arrives: Attempts version 1 → conflict!
     * 
     * Expected (after fix): Second save detects version conflict and merges
     */
    public function test_mobile_retry_with_network_delay_now_merges(): void
    {
        $note = $this->user->notes()->create([
            'title' => 'Mobile Note',
            'content' => 'Original',
        ]);

        $v1 = $note->version;
        $editA = 'Original - Edit A (slower network)';
        $editB = 'Original - Edit A - Edit B (retry)';

        // Simulate slow network: Save A sent with version 1
        $responseA = $this->patchJson("/api/notes/{$note->id}", [
            'title' => 'Mobile Note',
            'content' => $editA,
            'category' => null,
            'color' => '#FFFFFF',
            'version' => $v1,
        ]);
        
        $responseA->assertOk();
        $v2 = $responseA->json('data.version');

        // User thinks it didn't save, retries with Edit B using OLD version
        $responseB = $this->patchJson("/api/notes/{$note->id}", [
            'title' => 'Mobile Note',
            'content' => $editB,
            'category' => null,
            'color' => '#FFFFFF',
            'version' => $v1,  // Using OLD version - triggers conflict
        ]);

        // ✅ AFTER FIX: Second save detects conflict (409) and merges
        $responseB->assertStatus(409);
        $dataB = $responseB->json('data');
        
        // Both edits should be in merged result
        $this->assertStringContainsString('Edit A', $dataB['content']);
        $this->assertStringContainsString('Edit B', $dataB['content']);
        
        dump('✅ MOBILE RETRY CONFLICT DETECTED AND MERGED');
        dump('Both network-delayed and retry edits preserved');
    }

    /**
     * TEST 5: Async collaboration - Now safe with versioning
     * 
     * Scenario: Collaboration across time by same user on different devices
     * - Device 1: Loads note with version 1, edits at 9am, saves with version 1 → succeeds
     * - Device 2: Loads note with version 1 (simultaneous load)
     * - Device 2: Edits at 10am, saves with version 1 → conflict!
     * 
     * Expected (after fix): Second save merges with first
     */
    public function test_async_edits_different_devices_now_merged(): void
    {
        $note = $this->user->notes()->create([
            'title' => 'Working Document',
            'content' => 'Original content',
        ]);

        $v1 = $note->version;

        // Device 1 edits at "9am" with version 1
        $r1 = $this->patchJson("/api/notes/{$note->id}", [
            'title' => 'Working Document',
            'content' => 'Original content - Device 1 added this at 9am',
            'category' => null,
            'color' => '#FFFFFF',
            'version' => $v1,
        ]);

        $r1->assertOk();
        $v2 = $r1->json('data.version');

        // Device 2 had loaded note at "9am" with version 1
        // Makes different edit at "10am" and saves with version 1
        $r2 = $this->patchJson("/api/notes/{$note->id}", [
            'title' => 'Working Document',
            'content' => 'Original content - Device 2 added this at 10am',
            'category' => null,
            'color' => '#FFFFFF',
            'version' => $v1,  // Using version from simultaneous load - triggers conflict
        ]);

        // ✅ AFTER FIX: Conflict detected and auto-merged
        $r2->assertStatus(409);
        $data2 = $r2->json('data');
        
        // Both device contributions preserved
        $this->assertStringContainsString('Device 1 added this at 9am', $data2['content']);
        $this->assertStringContainsString('Device 2 added this at 10am', $data2['content']);
        
        dump('✅ ASYNC DEVICE EDITS DETECTED AND MERGED');
        dump('Both device contributions preserved across time');
        dump('Merged content:', $data2['content']);
    }

    /**
     * TEST 6: Concurrent metadata and content - Conflict resolution
     * 
     * Scenario: Conflict in both metadata and content
     * - Device 1: Changes title AND content, saves with version 1 → succeeds
     * - Device 2: Changes category AND content, saves with version 1 → conflict!
     * 
     * Expected (after fix): 
     * - Title: Device 2's value wins (last writer for metadata)
     * - Category: Device 2's value wins (last writer for metadata)
     * - Content: Both additions are intelligently merged
     * 
     * Note: For metadata fields, "last writer wins" is predictable but means
     * the arriving conflict request's values override earlier changes.
     * To preserve device 1's title, it would need to handle the conflict
     * and re-save with the merged value.
     */
    public function test_concurrent_content_and_metadata_conflict_now_merged(): void
    {
        $note = $this->user->notes()->create([
            'title' => 'Original Title',
            'content' => 'Line 1
Line 2
Line 3',
            'category' => null,
            'color' => '#FFFFFF',
        ]);

        $v1 = $note->version;

        // Device 1: Change title + append to content
        $r1 = $this->patchJson("/api/notes/{$note->id}", [
            'title' => 'Device 1 Title',
            'content' => 'Line 1
Line 2
Line 3
Device 1 Addition',
            'category' => null,
            'color' => '#FFFFFF',
            'version' => $v1,
        ]);

        $r1->assertOk();
        $v2 = $r1->json('data.version');
        $device1Title = $r1->json('data.title');

        // Device 2: Change category + prepend to content (had version 1)
        // Device 2 sends the original title (from their loaded state)
        $r2 = $this->patchJson("/api/notes/{$note->id}", [
            'title' => 'Original Title',  // What device 2 loaded (doesn't match current)
            'content' => 'Device 2 Prefix
Line 1
Line 2
Line 3',
            'category' => 'Work',
            'color' => '#FFFFFF',
            'version' => $v1,  // Using OLD version - triggers conflict
        ]);

        // ✅ AFTER FIX: Conflict detected and merged
        $r2->assertStatus(409);
        $data2 = $r2->json('data');
        
        // Verify merge results
        // Last-writer-wins for metadata: Device 2's title wins
        $this->assertEquals('Original Title', $data2['title']);
        // Device 2's category wins
        $this->assertEquals('Work', $data2['category']);
        
        // Both content changes should be present (Device 1's append + Device 2's prepend)
        $this->assertStringContainsString('Device 1 Addition', $data2['content']);
        $this->assertStringContainsString('Device 2 Prefix', $data2['content']);
        
        dump('✅ COMPLEX CONFLICT DETECTED AND MERGED');
        dump('Metadata fields: Device 2 (arriving conflict) values used');
        dump('Content: Both additions merged');
        dump('Title:', $data2['title'], 'Category:', $data2['category']);
    }

    /**
     * DIAGNOSTIC TEST: Verify API now returns version info
     * 
     * This test inspects what the updated API sends/receives
     * to confirm version tracking is active
     */
    public function test_inspect_updated_api_response_includes_version(): void
    {
        $note = $this->user->notes()->create([
            'title' => 'Diagnostic Note',
            'content' => 'Original content',
        ]);

        // Check what GET returns
        $getResponse = $this->getJson("/api/notes/{$note->id}");
        $getResponse->assertOk();
        
        $data = $getResponse->json('data');
        
        dump('✅ UPDATED API GET response includes:');
        dump('  id:', $data['id'] ?? 'missing');
        dump('  title:', $data['title'] ?? 'missing');
        dump('  content:', $data['content'] ?? 'missing');
        dump('  updated_at:', $data['updated_at'] ?? 'missing');
        dump('  created_at:', $data['created_at'] ?? 'missing');
        dump('  version:', $data['version'] ?? 'MISSING');
        dump('  last_conflict:', $data['last_conflict'] ?? 'none recorded yet');
        
        $this->assertNotNull($data['version'], 'Version field must be present');
        
        // Check what PATCH accepts
        $patchResponse = $this->patchJson("/api/notes/{$note->id}", [
            'title' => 'Updated title',
            'content' => 'Updated content',
            'version' => $data['version'],
            'category' => null,
            'color' => '#FFFFFF',
        ]);

        $patchResponse->assertOk();
        $patchData = $patchResponse->json('data');
        
        dump('✅ UPDATED API PATCH:');
        dump('  Accepts: title, content, category, color, version');
        dump('  Version validation: ACTIVE (409 on mismatch)');
        dump('  Conflict detection: ACTIVE (auto-merge on conflict)');
        dump('  Version incremented after update:', $patchData['version']);
    }
}
