# Password Recovery Feature – Complete File Inventory

## Overview
This document provides a comprehensive list of all files that will be **created** and **modified** during the implementation of the password recovery feature with 4-digit PIN-based recovery.

**Total Implementation Scope**:
- **Files to Create**: 10
- **Files to Modify**: 10
- **Total Files Affected**: 20

---

## Part 1: Files to Be Created

### 1.1 Backend – Controllers

**File**: `app/Http/Controllers/Api/PasswordRecoveryController.php`
- **Status**: NEW
- **Purpose**: Implements password recovery endpoints
- **Methods**:
  - `verify(Request)` → `POST /api/password-recovery/verify`
  - `reset(Request)` → `POST /api/password-recovery/reset`
- **Responsibilities**:
  - Validate email and PIN
  - Check rate limiting
  - Set session recovery flag
  - Validate new password
  - Update user password
  - Clear recovery session
- **Dependencies**: `User` model, rate limiter, session
- **Approx. LOC**: 120–150

---

### 1.2 Database – Migrations

**File**: `database/migrations/YYYY_MM_DD_HHMMSS_add_password_recovery_to_users_table.php`
- **Status**: NEW
- **Purpose**: Add password recovery PIN columns to users table
- **Columns Added**:
  - `password_reset_pin` (string, 60, nullable) – stores hashed PIN
  - `password_reset_pin_attempts` (integer, default 0) – rate limiting counter
  - `password_reset_pin_last_attempt_at` (timestamp, nullable) – throttle tracking
- **Approx. LOC**: 40–50

---

### 1.3 Backend – Tests

**File**: `tests/Feature/PasswordRecoveryTest.php`
- **Status**: NEW
- **Purpose**: Comprehensive tests for password recovery workflow
- **Test Cases** (~20 tests):
  - Registration with PIN validation
  - Valid PIN verification
  - Invalid PIN/email handling
  - Rate limiting enforcement
  - Expired session flag handling
  - Password reset validation
  - PIN management for authenticated users
  - Edge cases (concurrent attempts, repeated PINs, etc.)
- **Dependencies**: `RefreshDatabase`, `User` factory
- **Approx. LOC**: 350–450

---

### 1.4 Frontend – Components (React/TypeScript)

**File**: `resources/js/PasswordRecoveryForm.tsx`
- **Status**: NEW
- **Purpose**: Reusable form component for PIN verification
- **Features**:
  - Email input field
  - 4-digit PIN input field (password-masked)
  - Verify button with loading state
  - Error message display (with field-level errors)
  - Success callback
- **Dependencies**: Mantine UI, `api.ts`
- **Approx. LOC**: 120–160

---

**File**: `resources/js/PasswordResetForm.tsx`
- **Status**: NEW
- **Purpose**: Reusable form component for setting new password
- **Features**:
  - New password input
  - Confirm password input
  - Submit button with loading state
  - Client-side validation (min length, match check)
  - Error message display
  - Success callback
- **Dependencies**: Mantine UI, `api.ts`
- **Approx. LOC**: 130–180

---

**File**: `resources/js/PasswordRecoveryPinModal.tsx`
- **Status**: NEW
- **Purpose**: Modal component for authenticated users to manage their recovery PIN
- **Features**:
  - Current password verification field
  - New PIN input field (4 digits)
  - Confirm PIN input field
  - Submit button with loading state
  - Error and success messages
  - Close/cancel button
  - Modal overlay (Mantine Modal or Portal)
- **Dependencies**: Mantine UI, `api.ts`, React hooks
- **Approx. LOC**: 150–200

---

**File**: `resources/js/SetPinForm.tsx` (optional, can be inline in AuthApp)
- **Status**: NEW (or inline in AuthApp.tsx)
- **Purpose**: Form component for setting PIN during registration
- **Features**:
  - 4-digit PIN input field
  - Confirm PIN input field
  - Validation (digits only, no repeats)
  - Error messages
  - Integrated into registration flow
- **Dependencies**: Mantine UI, React hooks
- **Approx. LOC**: 100–150 (or inline, +80 LOC in AuthApp)

---

### 1.5 Frontend – Tests (Vitest)

**File**: `resources/js/test/PasswordRecoveryForm.test.tsx`
- **Status**: NEW
- **Purpose**: Unit tests for PasswordRecoveryForm component
- **Coverage**:
  - Renders correctly
  - Input validation
  - Submission handling
  - Error display
  - Loading state
- **Dependencies**: Vitest, Testing Library, Mantine
- **Approx. LOC**: 80–120

---

**File**: `resources/js/test/PasswordResetForm.test.tsx`
- **Status**: NEW
- **Purpose**: Unit tests for PasswordResetForm component
- **Coverage**:
  - Renders correctly
  - Password match validation
  - Min length validation
  - Submission handling
  - Error display
- **Dependencies**: Vitest, Testing Library, Mantine
- **Approx. LOC**: 80–120

---

**File**: `resources/js/test/PasswordRecoveryPinModal.test.tsx`
- **Status**: NEW
- **Purpose**: Unit tests for PIN management modal
- **Coverage**:
  - Modal open/close
  - Form submission
  - Current password verification
  - PIN validation
  - Error handling
- **Dependencies**: Vitest, Testing Library, Mantine
- **Approx. LOC**: 100–150

---

### 1.6 Configuration (Optional)

**File**: `config/password-recovery.php` (optional)
- **Status**: NEW (optional; can be hardcoded in controller)
- **Purpose**: Centralized configuration for password recovery
- **Config Keys**:
  - `session_ttl` (10 minutes)
  - `rate_limit_attempts` (5)
  - `rate_limit_period` (15 minutes)
  - `pin_format_regex` (4 digits, no repeats)
- **Approx. LOC**: 20–30

---

## Part 2: Files to Be Modified

### 2.1 Backend – Models

**File**: `app/Models/User.php`
- **Status**: MODIFIED
- **Changes**:
  - Add `password_reset_pin` to `$hidden` array (never return in JSON)
  - Add `password_reset_pin_attempts` to `$fillable` or handle via update
  - Add method `verifyPasswordRecoveryPin(string $pin): bool` – hash-check user's PIN
  - Add method `setPasswordRecoveryPin(string $pin): void` – hash and store PIN
  - Add method `incrementRecoveryAttempts(): void` – increment counter
  - Add method `resetRecoveryAttempts(): void` – reset counter after success
  - Update `$casts` if needed for timestamps
- **Approx. LOC Added**: 40–60

---

### 2.2 Backend – Controllers

**File**: `app/Http/Controllers/Api/AuthController.php`
- **Status**: MODIFIED
- **Changes**:
  - Extend `register(Request)` to:
    - Accept `password_reset_pin` in payload
    - Validate PIN (4 digits, no repeats)
    - Call `User::create()` with PIN included
    - Confirm PIN is hashed before storage
  - Add validation rules for PIN in register method
  - Add error handling for PIN validation failures
- **Approx. LOC Added**: 20–40

---

### 2.3 Routes

**File**: `routes/api.php`
- **Status**: MODIFIED
- **Changes**:
  - Add public routes:
    - `POST /password-recovery/verify` → `PasswordRecoveryController@verify`
    - `POST /password-recovery/reset` → `PasswordRecoveryController@reset`
  - Add authenticated route:
    - `PATCH /users/password-recovery-pin` → `PasswordRecoveryController@updatePin`
  - Apply rate limiting middleware to verify endpoint
  - Consider grouping under `password-recovery` prefix
- **Approx. LOC Added**: 15–25

---

### 2.4 Frontend – Authentication Flow

**File**: `resources/js/AuthApp.tsx`
- **Status**: MODIFIED
- **Changes**:
  - Add state for password recovery mode:
    - `mode: 'login' | 'register' | 'password-recovery' | 'password-reset'`
    - `recoveryEmail: string`
    - `recoveryVerified: boolean`
  - Add "Forgot password?" link on login form
  - Conditionally render:
    - `<PasswordRecoveryForm />` when recovering
    - `<PasswordResetForm />` after PIN verified
  - Add PIN input field to register form
  - Handle form submissions for recovery flow
  - Add helper function to call recovery API endpoints
- **Approx. LOC Added**: 150–250

---

### 2.5 Frontend – Main App

**File**: `resources/js/NoteNestApp.tsx`
- **Status**: MODIFIED
- **Changes**:
  - Add state to track if settings modal is open
  - Modify sidebar user name to be clickable
  - Add modal/overlay component:
    - Render `<PasswordRecoveryPinModal />` when modal is open
    - Add settings/logout options
  - Handle modal open/close
  - Pass user data to modal
  - Add close callbacks
- **Approx. LOC Added**: 80–120

---

### 2.6 Frontend – API Helpers

**File**: `resources/js/api.ts`
- **Status**: MODIFIED
- **Changes**:
  - Add helper function `verifyRecoveryPin(email, pin): Promise<Response>`
  - Add helper function `resetPassword(password, passwordConfirmation): Promise<Response>`
  - Add helper function `updateRecoveryPin(currentPassword, newPin): Promise<Response>`
  - Reuse existing `apiFetch()` for all requests
  - Handle CSRF token initialization (already done by `apiFetch`)
- **Approx. LOC Added**: 25–40

---

### 2.7 Frontend – Styling

**File**: `resources/js/App.css`
- **Status**: MODIFIED
- **Changes**:
  - Add styles for recovery forms (inputs, buttons, error messages)
  - Add styles for modal/overlay
  - Add styles for PIN input field (masked text, monospace)
  - Add responsive styles for mobile
  - Add animation/transition classes
- **Approx. LOC Added**: 80–120

---

**File**: `resources/js/index.css`
- **Status**: MODIFIED (if needed)
- **Changes**:
  - Add any global utility classes for recovery UI
  - Add animation keyframes if used
  - Add CSS variables for colors/spacing (if applicable)
- **Approx. LOC Added**: 0–30 (likely minimal)

---

### 2.8 Tests

**File**: `tests/Feature/AuthApiTest.php`
- **Status**: MODIFIED
- **Changes**:
  - Add test `test_user_can_register_with_password_recovery_pin()` – verify PIN acceptance
  - Add test `test_registration_requires_valid_password_recovery_pin()` – test PIN validation
  - Add test `test_registration_rejects_repeating_pin_digits()` – test anti-brute-force rule
  - Add test `test_password_recovery_pin_is_hashed_in_database()` – confirm hashing
  - Add test `test_password_recovery_pin_is_not_returned_in_response()` – confirm hidden field
- **Approx. LOC Added**: 60–100

---

### 2.9 Documentation

**File**: `README.md`
- **Status**: MODIFIED
- **Changes**:
  - Add password recovery to Feature list
  - Update "API Endpoints" section:
    - Add `POST /api/password-recovery/verify`
    - Add `POST /api/password-recovery/reset`
    - Add `PATCH /api/users/password-recovery-pin`
  - Add "Password Recovery" subsection under "API Endpoints" with examples
  - Update "Security and Validation" section to mention PIN validation rules
  - Add workflow diagram or steps for recovery process (optional)
- **Approx. LOC Added**: 40–60

---

### 2.10 Environment Example

**File**: `.env.example`
- **Status**: MODIFIED (optional)
- **Changes**:
  - Add password recovery configuration variables:
    - `PASSWORD_RECOVERY_SESSION_TTL=600`
    - `PASSWORD_RECOVERY_RATE_LIMIT_ATTEMPTS=5`
    - `PASSWORD_RECOVERY_RATE_LIMIT_PERIOD=900`
  - Add comments explaining each variable
- **Approx. LOC Added**: 10–15 (optional, can skip if hardcoded)

---

## Part 3: File Hierarchy Summary

```
NoteNest Project Root
│
├── 📁 app/
│   └── 📁 Http/Controllers/Api/
│       ├── AuthController.php                    [MODIFIED]
│       ├── NoteController.php                    [unchanged]
│       ├── NoteAttachmentController.php          [unchanged]
│       └── PasswordRecoveryController.php        [NEW]
│
├── 📁 database/
│   ├── 📁 migrations/
│   │   ├── 0001_01_01_000000_create_users_table.php        [unchanged]
│   │   ├── [other migrations...]                            [unchanged]
│   │   └── YYYY_MM_DD_HHMMSS_add_password_recovery_to_users_table.php  [NEW]
│   └── 📁 factories/
│       └── UserFactory.php                       [unchanged]
│
├── 📁 config/
│   ├── app.php                                   [unchanged]
│   ├── auth.php                                  [unchanged]
│   └── password-recovery.php                     [NEW] (optional)
│
├── 📁 resources/js/
│   ├── AuthApp.tsx                               [MODIFIED]
│   ├── NoteNestApp.tsx                           [MODIFIED]
│   ├── api.ts                                    [MODIFIED]
│   ├── App.css                                   [MODIFIED]
│   ├── index.css                                 [MODIFIED]
│   │
│   ├── PasswordRecoveryForm.tsx                  [NEW]
│   ├── PasswordResetForm.tsx                     [NEW]
│   ├── PasswordRecoveryPinModal.tsx              [NEW]
│   ├── SetPinForm.tsx                            [NEW] (or inline in AuthApp)
│   │
│   └── 📁 test/
│       ├── PasswordRecoveryForm.test.tsx         [NEW]
│       ├── PasswordResetForm.test.tsx            [NEW]
│       └── PasswordRecoveryPinModal.test.tsx     [NEW]
│
├── 📁 tests/Feature/
│   ├── AuthApiTest.php                           [MODIFIED]
│   ├── PasswordRecoveryTest.php                  [NEW]
│   └── [other tests...]                          [unchanged]
│
├── 📁 routes/
│   └── api.php                                   [MODIFIED]
│
├── 📁 bootstrap/
│   └── app.php                                   [unchanged]
│
├── README.md                                     [MODIFIED]
├── .env.example                                  [MODIFIED] (optional)
│
└── IMPLEMENTATION_PLAN_PASSWORD_RECOVERY.md      [NEW] (planning doc)
    manual.md                                     [NEW] (from inspection)
```

---

## Part 4: Detailed Line-of-Code Estimates

| Component | File | Type | LOC Added | Category |
|---|---|---|---|---|
| **Backend Controller** | PasswordRecoveryController.php | NEW | 120–150 | Logic |
| **Model Methods** | User.php | MODIFIED | 40–60 | Logic |
| **Auth Controller** | AuthController.php | MODIFIED | 20–40 | Logic |
| **Routes** | api.php | MODIFIED | 15–25 | Config |
| **Migration** | add_password_recovery_to_users_table.php | NEW | 40–50 | Schema |
| **Backend Tests** | PasswordRecoveryTest.php | NEW | 350–450 | Tests |
| **Auth Tests** | AuthApiTest.php | MODIFIED | 60–100 | Tests |
| | | | | |
| **Recovery Form** | PasswordRecoveryForm.tsx | NEW | 120–160 | UI |
| **Reset Form** | PasswordResetForm.tsx | NEW | 130–180 | UI |
| **PIN Modal** | PasswordRecoveryPinModal.tsx | NEW | 150–200 | UI |
| **Set PIN Form** | SetPinForm.tsx (or inline) | NEW | 80–150 | UI |
| **Auth Flow** | AuthApp.tsx | MODIFIED | 150–250 | UI |
| **Main App** | NoteNestApp.tsx | MODIFIED | 80–120 | UI |
| **API Helpers** | api.ts | MODIFIED | 25–40 | Logic |
| **Styling** | App.css | MODIFIED | 80–120 | Style |
| **Styling** | index.css | MODIFIED | 0–30 | Style |
| **Frontend Tests** | PasswordRecoveryForm.test.tsx | NEW | 80–120 | Tests |
| **Frontend Tests** | PasswordResetForm.test.tsx | NEW | 80–120 | Tests |
| **Frontend Tests** | PasswordRecoveryPinModal.test.tsx | NEW | 100–150 | Tests |
| **Config** | password-recovery.php | NEW (opt.) | 20–30 | Config |
| **Docs** | README.md | MODIFIED | 40–60 | Docs |
| **Docs** | .env.example | MODIFIED (opt.) | 10–15 | Docs |
| | | | | |
| | **TOTAL** | | **2,220–3,195** | |

**Average Estimate: ~2,700 LOC**

---

## Part 5: Dependencies Between Files

```
graph
  PasswordRecoveryController.php -> User.php (model methods)
  PasswordRecoveryController.php -> routes/api.php (endpoint registration)
  
  AuthController.php -> User.php (register with PIN)
  AuthController.php -> tests/Feature/AuthApiTest.php (testing)
  
  api.php -> PasswordRecoveryController.php (route binding)
  api.php -> rate limiting (implicit dependency)
  
  migration (add_password_recovery...) -> User model (schema)
  
  AuthApp.tsx -> PasswordRecoveryForm.tsx (import & render)
  AuthApp.tsx -> PasswordResetForm.tsx (import & render)
  AuthApp.tsx -> api.ts (recovery endpoints)
  
  NoteNestApp.tsx -> PasswordRecoveryPinModal.tsx (import & render)
  NoteNestApp.tsx -> api.ts (update PIN endpoint)
  
  PasswordRecoveryForm.tsx -> api.ts (verifyRecoveryPin)
  PasswordResetForm.tsx -> api.ts (resetPassword)
  PasswordRecoveryPinModal.tsx -> api.ts (updateRecoveryPin)
  
  All frontend components -> Mantine UI (imports)
  
  *Test files -> production files (testing)
```

---

## Part 6: Implementation Checklist

### Phase 1: Database & Backend Scaffolding
- [ ] Create migration file
- [ ] Create PasswordRecoveryController
- [ ] Update User model (methods + attributes)
- [ ] Create PasswordRecoveryTest.php
- [ ] Add routes to api.php
- [ ] Run migration and test backend

### Phase 2: Auth Integration
- [ ] Update AuthController::register() for PIN
- [ ] Update AuthApiTest.php for PIN tests
- [ ] Run auth tests
- [ ] Manual testing of registration

### Phase 3: Frontend Components
- [ ] Create PasswordRecoveryForm.tsx
- [ ] Create PasswordResetForm.tsx
- [ ] Create PasswordRecoveryPinModal.tsx
- [ ] Create SetPinForm.tsx (or inline)
- [ ] Create corresponding test files
- [ ] Run frontend tests

### Phase 4: Integration
- [ ] Update AuthApp.tsx
- [ ] Update NoteNestApp.tsx
- [ ] Update api.ts with helpers
- [ ] Update App.css and index.css
- [ ] Update README.md
- [ ] Update .env.example (optional)

### Phase 5: Testing & QA
- [ ] Run full test suite (PHPUnit + Vitest)
- [ ] Manual end-to-end testing
- [ ] Test all edge cases
- [ ] Security review
- [ ] Code review

---

## Part 7: Notes on File Organization

1. **Backend components** follow Laravel's directory structure (Controllers, Models, etc.)
2. **Frontend components** use React + TypeScript conventions with `.tsx` extension
3. **Tests** match production file locations (parallel structure)
4. **Configuration** placed in `config/` for consistency with Laravel
5. **Migrations** named with timestamp to maintain migration order
6. **No breaking changes** to existing code; all modifications are additive

---

## Part 8: Version Control Recommendations

**Commit Structure** (suggested):
1. `Commit: Database migration for password recovery PIN`
2. `Commit: Add PasswordRecoveryController and routes`
3. `Commit: Update User model and AuthController for PIN support`
4. `Commit: Add backend tests for password recovery`
5. `Commit: Create frontend recovery components`
6. `Commit: Integrate recovery flow into AuthApp and NoteNestApp`
7. `Commit: Add frontend tests and styling`
8. `Commit: Update documentation and README`

**Branch Name Suggestion**: `feature/password-recovery`

---

## Appendix: File Creation Order

**Recommended order for implementation**:

1. `database/migrations/YYYY_MM_DD_HHMMSS_add_password_recovery_to_users_table.php`
2. `app/Models/User.php` (modify)
3. `app/Http/Controllers/Api/PasswordRecoveryController.php`
4. `routes/api.php` (modify)
5. `app/Http/Controllers/Api/AuthController.php` (modify)
6. `tests/Feature/PasswordRecoveryTest.php`
7. `tests/Feature/AuthApiTest.php` (modify)
8. `resources/js/api.ts` (modify)
9. `resources/js/PasswordRecoveryForm.tsx`
10. `resources/js/PasswordResetForm.tsx`
11. `resources/js/SetPinForm.tsx`
12. `resources/js/PasswordRecoveryPinModal.tsx`
13. `resources/js/test/PasswordRecoveryForm.test.tsx`
14. `resources/js/test/PasswordResetForm.test.tsx`
15. `resources/js/test/PasswordRecoveryPinModal.test.tsx`
16. `resources/js/AuthApp.tsx` (modify)
17. `resources/js/NoteNestApp.tsx` (modify)
18. `resources/js/App.css` (modify)
19. `resources/js/index.css` (modify)
20. `README.md` (modify)
21. `.env.example` (modify, optional)
22. `config/password-recovery.php` (optional)

**Rationale**: Database and backend logic first, then tests, then frontend, then styling and documentation.

---

**Document Complete**

*This inventory was created from full codebase inspection on 2026-12-06.*
*No code modifications have been made.*
