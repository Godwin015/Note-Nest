# Password Recovery Feature – Quick Reference Guide

**Status**: ✅ FULLY IMPLEMENTABLE | **Effort**: 2–3 weeks | **Risk**: Low

---

## 📋 Files at a Glance

### 🔴 Files to CREATE (10 total)

**Backend** (3):
1. `app/Http/Controllers/Api/PasswordRecoveryController.php` – Recovery logic
2. `database/migrations/YYYY_MM_DD_*_add_password_recovery_to_users_table.php` – Schema
3. `tests/Feature/PasswordRecoveryTest.php` – Backend tests

**Frontend** (4):
4. `resources/js/PasswordRecoveryForm.tsx` – Email + PIN verification form
5. `resources/js/PasswordResetForm.tsx` – New password form
6. `resources/js/PasswordRecoveryPinModal.tsx` – Settings modal for authenticated users
7. `resources/js/SetPinForm.tsx` – PIN input during registration

**Tests** (3):
8. `resources/js/test/PasswordRecoveryForm.test.tsx`
9. `resources/js/test/PasswordResetForm.test.tsx`
10. `resources/js/test/PasswordRecoveryPinModal.test.tsx`

---

### 🟡 Files to MODIFY (10 total)

**Backend** (4):
1. `app/Models/User.php` – Add PIN storage & verification methods
2. `app/Http/Controllers/Api/AuthController.php` – Update register() for PIN
3. `routes/api.php` – Add recovery routes
4. `tests/Feature/AuthApiTest.php` – Add PIN registration tests

**Frontend** (5):
5. `resources/js/AuthApp.tsx` – Add recovery flow (forgot password, set PIN)
6. `resources/js/NoteNestApp.tsx` – Add settings modal trigger
7. `resources/js/api.ts` – Add recovery API helpers
8. `resources/js/App.css` – Add recovery form styles
9. `resources/js/index.css` – Add global recovery styles (if needed)

**Docs** (1):
10. `README.md` – Document recovery feature & endpoints

---

## 🔄 User Flow

```
┌─────────────────────────────────────────────────────────────┐
│                     NoteNest Password Recovery              │
└─────────────────────────────────────────────────────────────┘

SIGNUP FLOW:
  1. User fills registration form + enters 4-digit PIN
  2. Backend hashes PIN and stores it
  3. User logs in normally

FORGOT PASSWORD FLOW:
  1. User clicks "Forgot password?" on login page
  2. User enters email + 4-digit PIN
  3. Backend verifies PIN (hash-check)
  4. Session flag set for 10 minutes
  5. User enters new password
  6. Backend validates & updates password
  7. User redirected to login

MANAGE PIN FLOW (authenticated):
  1. User clicks their name in sidebar
  2. Settings modal opens
  3. User enters current password + new PIN
  4. Backend verifies password, hashes new PIN
  5. PIN updated in database
```

---

## 🛡️ Security Features

| Feature | Implementation |
|---------|---|
| **PIN Storage** | Hashed with bcrypt |
| **PIN Verification** | Hash::check() (no plain-text) |
| **Brute Force** | 5 attempts per 15 min per IP |
| **Session Security** | 10-min TTL on recovery flag |
| **Info Leakage** | Generic errors ("Invalid email or PIN") |
| **Password Reset** | Min 8 chars, confirmed, different from old |
| **No Auto-Login** | User must log in again after reset |
| **UI Masking** | PIN input masked (dots) |

---

## 📊 Database Changes

**New columns on `users` table**:
```sql
ALTER TABLE users ADD COLUMN password_reset_pin VARCHAR(60) NULLABLE;
ALTER TABLE users ADD COLUMN password_reset_pin_attempts INT DEFAULT 0;
ALTER TABLE users ADD COLUMN password_reset_pin_last_attempt_at TIMESTAMP NULLABLE;
```

**No new tables** (uses sessions for temporary recovery state)

---

## 🔌 API Endpoints

| Endpoint | Method | Auth | Purpose |
|----------|--------|------|---------|
| `/api/password-recovery/verify` | POST | Public | Verify email + PIN |
| `/api/password-recovery/reset` | POST | Recovery Session | Set new password |
| `/api/users/password-recovery-pin` | PATCH | ✅ Required | Update PIN |
| `/api/register` | POST | Public | Create account (adds PIN field) |

---

## 📝 Implementation Order

**Phase 1 (Backend)**: Days 1–4
- [ ] Create migration
- [ ] Create PasswordRecoveryController
- [ ] Update User model
- [ ] Add routes
- [ ] Write & run backend tests

**Phase 2 (Auth Integration)**: Days 5–6
- [ ] Update AuthController
- [ ] Update AuthApiTest
- [ ] Manual testing

**Phase 3 (Frontend)**: Days 7–10
- [ ] Create 4 components
- [ ] Create 3 test files
- [ ] Run frontend tests

**Phase 4 (Integration)**: Days 11–13
- [ ] Update AuthApp
- [ ] Update NoteNestApp
- [ ] Update api.ts
- [ ] Add styling
- [ ] Manual end-to-end testing

**Phase 5 (Polish)**: Days 14–15
- [ ] Update README
- [ ] Final test run
- [ ] Code review
- [ ] Ready for deployment

---

## 💾 LOC Estimates

| Component | LOC | Type |
|-----------|-----|------|
| PasswordRecoveryController | 120–150 | Logic |
| User model updates | 40–60 | Methods |
| AuthController updates | 20–40 | Integration |
| Routes | 15–25 | Config |
| Migration | 40–50 | Schema |
| Backend tests | 350–450 | Tests |
| Frontend components | 400–550 | UI |
| Frontend tests | 260–390 | Tests |
| Styling | 80–150 | CSS |
| **TOTAL** | **~2,700** | |

---

## ✅ Verification Checklist

Before deployment:

- [ ] All PHPUnit tests passing
- [ ] All Vitest tests passing
- [ ] Manual recovery flow tested
- [ ] Rate limiting tested (5 attempts limit)
- [ ] Session TTL verified (10 min)
- [ ] PIN hashing verified in database
- [ ] Generic error messages confirmed (no info leak)
- [ ] README updated
- [ ] Security review completed
- [ ] Code review approved

---

## 🎯 Key Benefits

✅ **Secure** – Hashed PINs, rate limiting, session TTL  
✅ **Simple** – No email dependency, no token management  
✅ **Fast** – Instant recovery (no email delay)  
✅ **Reliable** – User controls recovery mechanism (PIN)  
✅ **Testable** – Can achieve >90% test coverage  
✅ **Maintainable** – Follows existing project patterns  
✅ **Scalable** – No performance concerns  
✅ **Reversible** – Easy rollback if needed  

---

## ⚠️ Known Limitations

| Limitation | Mitigation |
|-----------|-----------|
| User forgets PIN | Admin reset function (future) |
| Easy-to-guess PIN (1111) | Reject repeating digits |
| VPN users hit rate limit faster | Acceptable trade-off |

---

## 📚 Documentation Included

1. ✅ **FEASIBILITY_ASSESSMENT.md** – High-level overview (this is it!)
2. ✅ **IMPLEMENTATION_PLAN_PASSWORD_RECOVERY.md** – Complete technical spec (18K words)
3. ✅ **FILES_TO_CREATE_AND_MODIFY.md** – Detailed file inventory (19K words)
4. ✅ **manual.md** – Full codebase inspection findings

---

## 🚀 Ready to Start?

1. Review **IMPLEMENTATION_PLAN_PASSWORD_RECOVERY.md**
2. Review **FILES_TO_CREATE_AND_MODIFY.md**
3. Create branch: `git checkout -b feature/password-recovery`
4. Begin Phase 1 with database migration
5. Follow implementation order above

**Questions?** See detailed specs linked above.

---

**Generated**: 2026-12-06 | **Status**: ✅ No code changes (planning only)
