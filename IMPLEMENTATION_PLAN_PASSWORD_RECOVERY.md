# Password Recovery Feature – Implementation Plan

## 1. Feasibility Assessment

### ✅ Implementable: Yes

This feature is **fully implementable** within the existing NoteNest architecture. The application has:
- A mature Laravel 12 backend with proper authentication patterns
- A React SPA with Mantine UI components already in place
- Established test infrastructure (PHPUnit + Vitest)
- Cookie-based Sanctum authentication (stateful API)
- Database migrations and model patterns in place
- No conflicting features or architectural constraints

### Key Advantages of Current Architecture
1. **Sanctum stateful mode** supports session-based recovery flows
2. **User model is extendable** without breaking existing code
3. **API validation patterns** already established (see `AuthController`)
4. **Frontend state management** with React hooks is straightforward
5. **Testing framework** is comprehensive (RefreshDatabase trait available)
6. **Database** has migrations, seeders, and factories ready

---

## 2. High-Level Implementation Strategy

### 2.1 Recovery PIN Model (User-Set)
Instead of server-generated tokens, users set their own 4-digit PIN during:
- **Registration**: prompted to create PIN alongside password
- **Account settings**: accessible from sidebar to view/update PIN
- **Forgot password**: user provides email + PIN for verification

### 2.2 Backend Flow (Laravel)
1. Add `password_reset_pin` column to users table (hashed)
2. Create `PasswordRecoveryController` for recovery endpoints
3. Add validation rules for 4-digit PIN format
4. Implement:
   - `POST /api/password-recovery/verify` – validate email + PIN
   - `POST /api/password-recovery/reset` – set new password after verification
   - `PATCH /api/users/password-recovery-pin` – update PIN (authenticated)
5. Add rate limiting on verify endpoint
6. Use session-based recovery state (authenticated by temporary session flag)

### 2.3 Frontend Flow (React)
1. **Login page**: Add "Forgot password?" link → Recovery form
2. **Recovery form**: Email + PIN fields → verification
3. **Password reset form**: New password + confirm → submission
4. **Account settings modal**: View/update PIN (from sidebar)
5. All tied to existing Mantine UI and AuthApp state management

### 2.4 Database Changes
1. Add `password_reset_pin` to users (hashed, nullable initially for migration safety)
2. Add `password_reset_attempts` for rate limiting (or use cache)
3. No recovery token table needed (PIN is permanent user attribute)

---

## 3. Detailed API Specification

### 3.1 Registration Enhancement
**Endpoint**: `POST /api/register`

**New payload field**:
```json
{
  "name": "John Doe",
  "email": "john@example.com",
  "password": "SecurePassword123",
  "password_confirmation": "SecurePassword123",
  "password_reset_pin": "1234"
}
```

**Validation**:
- `password_reset_pin`: required, 4 digits only, no repeating digits (1111, 2222 not allowed)

---

### 3.2 Password Recovery – Verification
**Endpoint**: `POST /api/password-recovery/verify`

**Public (no auth required)**

**Request**:
```json
{
  "email": "john@example.com",
  "password_reset_pin": "1234"
}
```

**Validation**:
- Email must exist
- PIN must be 4 digits
- PIN must match the user's stored (hashed) PIN
- Rate limiting: max 5 attempts per IP per 15 minutes

**Success Response (200)**:
```json
{
  "message": "PIN verified. You may now reset your password.",
  "recovery_verified": true
}
```
(Session flag set: `password_recovery_verified` = user_id, expires in 10 minutes)

**Failure (400/422)**:
```json
{
  "message": "Invalid email or recovery PIN.",
  "errors": {"email": ["User not found or PIN is incorrect."]}
}
```
(Generic message; no information leakage about whether email exists)

---

### 3.3 Password Recovery – Reset
**Endpoint**: `POST /api/password-recovery/reset`

**Semi-public** (requires session `password_recovery_verified` flag, no full auth)

**Request**:
```json
{
  "password": "NewPassword123",
  "password_confirmation": "NewPassword123"
}
```

**Validation**:
- Min 8 characters
- Must be confirmed
- Cannot be same as old password

**Success Response (200)**:
```json
{
  "message": "Password reset successfully. Please log in.",
  "redirect": "/login"
}
```
(Session flag cleared; user is NOT logged in; must log in again)

**Failure (422)**:
```json
{
  "message": "Password reset failed.",
  "errors": {"password": ["Password does not meet requirements."]}
}
```

---

### 3.4 Manage Recovery PIN (Authenticated)
**Endpoint**: `PATCH /api/users/password-recovery-pin`

**Requires auth**

**Request**:
```json
{
  "current_password": "CurrentPassword123",
  "password_reset_pin": "5678"
}
```

**Validation**:
- Current password must be correct (verify against hashed password)
- PIN must be 4 digits, no repeating
- PIN cannot be same as current PIN

**Success Response (200)**:
```json
{
  "message": "Recovery PIN updated successfully."
}
```

**Failure (401/422)**:
```json
{
  "message": "Current password is incorrect or PIN is invalid.",
  "errors": {"current_password": ["The password does not match our records."]}
}
```

---

## 4. Database Changes

### 4.1 New Migration: `add_password_recovery_to_users_table`

**Columns to add**:
- `password_reset_pin` (string, 60) – hashed 4-digit PIN
- `password_reset_pin_attempts` (int, default 0) – for rate limiting counter
- `password_reset_pin_last_attempt_at` (timestamp, nullable) – throttle tracking

**Index**:
- None required (lookups on `email` already indexed, PIN checks are on authenticated user only)

**Example SQL**:
```sql
ALTER TABLE users ADD COLUMN password_reset_pin VARCHAR(60) NULLABLE;
ALTER TABLE users ADD COLUMN password_reset_pin_attempts INT DEFAULT 0;
ALTER TABLE users ADD COLUMN password_reset_pin_last_attempt_at TIMESTAMP NULLABLE;
```

---

## 5. Files to be Modified

### Backend (PHP)

| File | Changes |
|---|---|
| `app/Http/Controllers/Api/AuthController.php` | Extend `register()` to accept and store `password_reset_pin`; add PIN validation logic |
| `app/Models/User.php` | Add `password_reset_pin` to hidden array; add method `verifyPasswordRecoveryPin()`; add method `hasVerifiedRecovery()` for session check; add accessor/mutator for hashing PIN |
| `bootstrap/app.php` | Add recovery-related route group and middleware if needed |
| `routes/api.php` | Add public recovery routes (`POST /password-recovery/verify`, `POST /password-recovery/reset`) and authenticated route (`PATCH /users/password-recovery-pin`) |

### Frontend (React/TypeScript)

| File | Changes |
|---|---|
| `resources/js/AuthApp.tsx` | Add state for password recovery mode; add recovery form UI; add set PIN form during registration; handle verification flow |
| `resources/js/NoteNestApp.tsx` | Add profile/settings modal; add PIN management UI; add trigger from sidebar (user name click) |
| `resources/js/api.ts` | Add helper functions for recovery endpoints: `verifyRecoveryPin()`, `resetPassword()`, `updateRecoveryPin()` |
| `resources/js/App.css` | Add styles for recovery forms, modals, PIN input field |
| `resources/js/index.css` | Add any global styles for recovery UI (if needed) |

### Configuration

| File | Changes |
|---|---|
| `config/app.php` | (No changes required; uses existing timezone/locale) |
| `.env.example` | Add `PASSWORD_RECOVERY_SESSION_TTL=600` (optional, documented) |

### Tests

| File | Changes |
|---|---|
| `tests/Feature/AuthApiTest.php` | Add tests for registration with PIN; add PIN validation tests |

### Documentation

| File | Changes |
|---|---|
| `README.md` | Update "API Endpoints" section to include recovery endpoints; update "Features" section to mention password recovery |

---

## 6. Files to be Created

### Backend (PHP)

| File | Purpose |
|---|---|
| `app/Http/Controllers/Api/PasswordRecoveryController.php` | New controller handling `verify()` and `reset()` endpoints |
| `database/migrations/YYYY_MM_DD_HHMMSS_add_password_recovery_to_users_table.php` | Add PIN columns to users table |
| `tests/Feature/PasswordRecoveryTest.php` | Comprehensive tests for recovery flow: successful recovery, invalid PIN, expired session, rate limiting, edge cases |

### Frontend (React/TypeScript)

| File | Purpose |
|---|---|
| `resources/js/PasswordRecoveryForm.tsx` | Reusable component: email + PIN input, verification, error handling |
| `resources/js/PasswordResetForm.tsx` | Reusable component: new password + confirm, submission, validation |
| `resources/js/PasswordRecoveryPinModal.tsx` | Modal for authenticated users to manage their recovery PIN |
| `resources/js/test/PasswordRecoveryForm.test.tsx` | Vitest tests for recovery form component |
| `resources/js/test/PasswordResetForm.test.tsx` | Vitest tests for reset form component |

### Configuration (Optional)

| File | Purpose |
|---|---|
| `config/password-recovery.php` | Configuration file for PIN validation rules, rate limiting thresholds, session TTL |

---

## 7. Implementation Phases

### Phase 1: Database & Backend Scaffolding
1. Create migration to add PIN columns
2. Create `PasswordRecoveryController`
3. Update `User` model (hashing, verification methods)
4. Add routes in `routes/api.php`
5. Write backend tests in `PasswordRecoveryTest.php`

**Estimated LOC**: 400–500 (controller, model, migration, tests)

### Phase 2: Authentication Integration
1. Update `AuthController::register()` to accept and validate PIN
2. Update `User::$fillable` and `$hidden`
3. Add PIN validation in registration tests
4. Implement session-based recovery state management

**Estimated LOC**: 150–200

### Phase 3: Frontend Components
1. Create `PasswordRecoveryForm.tsx` (email + PIN)
2. Create `PasswordResetForm.tsx` (new password)
3. Create `PasswordRecoveryPinModal.tsx` (settings)
4. Write Vitest tests for components

**Estimated LOC**: 600–800

### Phase 4: Integration
1. Update `AuthApp.tsx` to add recovery entry point and flow
2. Update `NoteNestApp.tsx` to add settings modal trigger
3. Update `api.ts` with recovery helpers
4. Update styling (`.css` files)
5. Update README

**Estimated LOC**: 500–700

### Phase 5: Testing & Hardening
1. Run full test suite
2. Manual testing of all recovery paths
3. Test edge cases (rate limiting, expired sessions, repeated attempts)
4. Security review (no information leakage, proper hashing)

**Estimated LOC**: 0 (testing only)

---

## 8. Security Considerations

### 8.1 PIN Storage
- **Hashed**: Use Laravel's `Hash::make()` with bcrypt (consistent with password hashing)
- **Verification**: Use `Hash::check()` to verify user-provided PIN against stored hash
- **Never stored plain-text**: Even in backups, PINs are hashed

### 8.2 Rate Limiting
- **Verify endpoint**: Max 5 attempts per IP per 15 minutes (using `Illuminate\Cache\RateLimiter`)
- **Track on User model**: `password_reset_pin_attempts` counter; reset on success or after TTL
- **Response**: Generic error message; no indication of whether email exists

### 8.3 Session-Based Recovery
- **Temporary flag**: `password_recovery_verified` set only after PIN verification
- **TTL**: 10 minutes (expires automatically via session driver)
- **Invalidation**: Cleared immediately after password reset or on logout
- **Validation**: Every reset attempt checks flag; missing/expired flag returns 401

### 8.4 No Information Leakage
- Verify endpoint returns: *"Invalid email or recovery PIN"* (not separately identifying which is wrong)
- Registration doesn't confirm email existence to unregistered users
- No recovery status endpoint (can't probe for valid accounts)

### 8.5 Password Reset Validation
- Cannot reuse current password (backend check)
- Min 8 characters (enforced)
- Confirmed in frontend before submission
- After reset, user must log in again (session not renewed)

### 8.6 Client-Side Security
- PIN input shown as dots (password field type)
- Recovery forms only shown in appropriate auth states
- DOMPurify still sanitizes all rendered content (consistency)
- No sensitive data stored in React state (cleared on unmount)

---

## 9. Component Structure (Frontend)

### AuthApp.tsx
```
Existing:
  - Login form
  - Register form

New:
  - mode: 'login' | 'register' | 'password-recovery' | 'password-reset'
  - recoveryEmail: string
  - recoveryVerified: boolean
  - Components:
    - <PasswordRecoveryForm /> (when mode === 'password-recovery')
    - <PasswordResetForm /> (when mode === 'password-reset' && recoveryVerified)
    - <SetPinForm /> (additional field on register form)
```

### NoteNestApp.tsx
```
Existing:
  - Sidebar with user name

New:
  - Modal trigger: onClick={user.name} → open settings
  - Modal overlay:
    - <PasswordRecoveryPinModal /> (edit PIN, requires current password)
    - Logout button
    - Other settings (future)
```

### New Components
1. **PasswordRecoveryForm**: Renders email + PIN fields, verify button, errors
2. **PasswordResetForm**: Renders new password + confirm fields, submit button, errors
3. **SetPinForm**: 4-digit PIN input, integrated into register form or standalone
4. **PasswordRecoveryPinModal**: Overlay for authenticated users, edit PIN

---

## 10. API Helper Functions (api.ts)

```typescript
// New exports
export async function verifyRecoveryPin(email: string, pin: string): Promise<Response>
export async function resetPassword(password: string, passwordConfirmation: string): Promise<Response>
export async function updateRecoveryPin(currentPassword: string, newPin: string): Promise<Response>

// Existing (no changes)
export async function apiFetch(...): Promise<Response>
export async function initializeCsrf(): Promise<void>
```

---

## 11. Test Strategy

### PHPUnit Tests (Backend – `PasswordRecoveryTest.php`)

**Registration with PIN**:
- ✓ User can register with a valid 4-digit PIN
- ✓ Registration rejects invalid PIN format (not digits, wrong length)
- ✓ Registration rejects repeating PIN digits (1111, 2222)
- ✓ PIN is hashed in database
- ✓ PIN is not returned in registration response

**PIN Verification**:
- ✓ Valid PIN verification succeeds and sets session flag
- ✓ Invalid PIN fails with generic error
- ✓ Non-existent email fails with generic error
- ✓ Rate limiting allows 5 attempts, then blocks
- ✓ Rate limiting resets after TTL (15 min)

**Password Reset**:
- ✓ Verified user can reset password
- ✓ Unverified user (no session flag) cannot reset
- ✓ Reset password cannot match old password
- ✓ Password must be 8+ characters
- ✓ Password must be confirmed
- ✓ Session flag cleared after reset
- ✓ User must log in again after reset (no auto-login)

**PIN Management (Authenticated)**:
- ✓ Authenticated user can update PIN
- ✓ Update requires current password verification
- ✓ New PIN must be valid format
- ✓ New PIN cannot match old PIN
- ✓ Invalid current password fails

**Edge Cases**:
- ✓ Recovery attempt with expired session flag returns 401
- ✓ Concurrent recovery attempts (via rate limiter)
- ✓ User deleting/recreating account with same email (clean slate)

### Vitest Tests (Frontend – in `resources/js/test/`)

**PasswordRecoveryForm.test.tsx**:
- ✓ Renders email + PIN inputs
- ✓ Shows validation errors from backend
- ✓ Disables submit while loading
- ✓ Calls `verifyRecoveryPin()` on submit
- ✓ Shows success message; calls callback to proceed to reset

**PasswordResetForm.test.tsx**:
- ✓ Renders password + confirm inputs
- ✓ Validates passwords match
- ✓ Disables submit while loading
- ✓ Calls `resetPassword()` on submit
- ✓ Shows success message; redirects to login

**PasswordRecoveryPinModal.test.tsx** (or via NoteNestApp.test.tsx):
- ✓ Opens when user name is clicked
- ✓ Renders PIN input + confirm
- ✓ Requires current password
- ✓ Validates PIN format
- ✓ Shows errors/success messages

**AuthApp Integration Tests**:
- ✓ Registration form shows PIN input
- ✓ Login page has "Forgot password?" link
- ✓ Full recovery flow: forgot → verify → reset → login

---

## 12. Potential Challenges & Mitigations

| Challenge | Mitigation |
|---|---|
| PIN brute-force attacks | Rate limit on verify endpoint (5 attempts/15 min per IP); hashed storage |
| Session hijacking during recovery | Short TTL (10 min) on `password_recovery_verified` flag; invalidate on logout |
| User forgets their own PIN | No recovery path; must contact admin or reset via email (future enhancement) |
| PIN reusability across accounts | PIN is per-user; no cross-account lookup |
| Information leakage on verify | Generic error messages; no "email not found" vs "PIN incorrect" distinction |
| Frontend state management | Use React state; clear on unmount; no localStorage of sensitive data |
| Concurrent password resets | Session flag tied to single user; subsequent requests validated before reset |
| Repeating PIN digits (easy to remember but weak) | Validation rule rejects 1111, 2222, etc. during registration/update |

---

## 13. Configuration & Environment Variables

### Optional Additions to `.env.example`

```bash
# Password Recovery
PASSWORD_RECOVERY_SESSION_TTL=600                    # seconds (10 min)
PASSWORD_RECOVERY_RATE_LIMIT_ATTEMPTS=5              # per IP per period
PASSWORD_RECOVERY_RATE_LIMIT_PERIOD=900              # seconds (15 min)
```

These can be read in a new config file or hardcoded with documentation.

---

## 14. Summary

| Aspect | Details |
|---|---|
| **Feasibility** | ✅ Fully implementable |
| **Scope** | Backend (3 endpoints) + Frontend (3 components) + Tests + Docs |
| **Database** | 1 migration, 3 columns added to users table |
| **Backend Files** | 1 controller, 1 model update, 1 route update, 1 migration, 1 test file |
| **Frontend Files** | 3 components, 2 test files, auth flow updates, API helpers |
| **Estimated LOC** | 2,200–2,800 (controller + models + tests + frontend + styling) |
| **Testing** | 20+ test cases (PHPUnit + Vitest) |
| **Security** | Hashed PINs, rate limiting, session-based verification, no information leakage |
| **User Experience** | Seamless flow: forgot → verify → reset → login |
| **Maintenance** | Modular, well-tested, documented, follows existing patterns |

---

## 15. Next Steps

1. **Review & Approval**: Confirm implementation plan with stakeholders
2. **Phase 1**: Create migration and backend controller
3. **Phase 2**: Integrate with auth endpoints
4. **Phase 3**: Build frontend components
5. **Phase 4**: Integration and styling
6. **Phase 5**: Testing and documentation
7. **Phase 6**: Code review and deployment

---

*Document generated from codebase inspection on 2026-12-06.*
*No code changes have been made; this is a planning document only.*
