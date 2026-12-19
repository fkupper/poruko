### Phase 1: Foundation & Tenancy (The Scaffolding)
**Goal:** Establish the absolute directory structure, get the Dockerized environments communicating, and allow users to create and join a shared Space.

**1. The Monorepo Directory Structure**
Create a root folder called `poruko` which will contain everything, orchestrated by a root `docker-compose.yml`:
```text
poruko/
├── api/                # The Laravel API API
│   └── .env            # Backend specific env vars
├── web/                # The React + Vite UI
│   └── .env            # Frontend env vars (e.g., VITE_API_BASE_URL)
├── docker-compose.yml  # Root orchestrator for homelab deployment
├── .gitignore
└── README.md
```

**2. Infrastructure & Backend (Laravel)**
*   **Initialization:** Run the Laravel installer inside the `api/` directory.
*   **Docker Orchestration:** Define your services in `docker-compose.yml`: `poruko-api` (PHP/Laravel), `poruko-web` (Node/Vite/Nginx), `poruko-db` (PostgreSQL), and `poruko-redis` (Redis).
*   **Authentication Scaffold:** Install and configure Laravel Sanctum, ensuring CORS settings accept requests from your frontend container.
*   **Database & APIs:** Create migrations and models for `users`, `ledgers`, and the `ledger_user` pivot table. Build the basic auth and tenancy endpoints (e.g., Register/Login, Create Ledger, Invite User).

**3. Frontend (React)**
*   **Initialization:** Run Vite with the `react-ts` template from the root directory.
*   **Core Libraries:** Set up **Tailwind CSS**, initialize **shadcn/ui**, and install React Router and **@tanstack/react-query**.
*   **API Client:** Create an Axios instance (or fetch wrapper) that automatically attaches the Sanctum Bearer token to all requests.
*   **Initial UI:** Build Auth screens, a Dashboard shell with navigation, and Tenancy UI (Create/Switch Space modals).

---

### Phase 2: Core Accounting Engine (The Ledger)
**Goal:** Prove the double-entry math works. Users can create accounts and log manual expenses.

*   **Backend:** Create migrations for `accounts`, `transactions`, and `postings`. Write the **`LedgerPostingService`** to handle transaction requests, calculate the split (starting with equal and individual rules), and wrap database inserts in a `DB::transaction()` to ensure total debits always equal total credits. Build the necessary CRUD APIs.
*   **Frontend:** Build the "Manage Accounts" page, an "Add Expense" modal (using shadcn forms and Zod validation), and a data table to view transaction history.

---

### Phase 3: Financial Profiles & The Proportional Rule (The Brains)
**Goal:** Introduce dynamic incomes and unlock the "Proportional" split rule.

*   **Backend:** Create migrations for `financial_profiles` with JSONB columns for incomes and deductions. Write the **`FinancialProfileService`** to calculate "Shareable Income" on the fly based on a given date. Upgrade the `LedgerPostingService` so it understands the proportional split rule.
*   **Frontend:** Build a "My Finances" page where users can add salary and deductions to dynamic form arrays. Update the "Add Expense" modal to include the new "Proportional" option.

---

### Phase 4: The Settlement Engine (The Lock)
**Goal:** Calculate who owes what at the end of the month and freeze the history.

*   **Backend:** Create migrations for `settlements`. Write the **`SettlementService`** with a `preview()` method (to calculate debts without saving) and an `execute()` method (to create transfer postings and save the settlement record). Update the `FinancialProfileService` to handle the bi-temporal "Branch vs. In-Place Edit" logic.
*   **Frontend:** Build the "Settle Up" dashboard widget to show pool progress and debts. Add a "Confirm Settlement" button that locks the month.

---

### Phase 5: Automation (The Helpers) ✅
**Goal:** Let the system handle rent and fixed bills automatically.

*   **Backend:** `recurring_transactions` table with bi-temporal modeling (`valid_from`/`valid_to`), soft deletes, and `credit_account_id`/`debit_account_id`. Artisan command `ledger:materialize` reads active blueprints and materializes them via `PostRecurringTransactionAction` (reuses `PostManualTransactionAction`). Supports weekly, monthly, and annual frequency. Scheduler runs hourly for correct timezone handling. CRUD API with bi-temporal edits (PATCH closes current row, creates new).
*   **Frontend:** "Recurring Bills" tab with list, add form, edit form, and delete. CalendarClock icon in nav.

---

### Phase 6: AI Ingestion (The Magic)
**Goal:** Bring Your Own Key (BYOK) bank statement parsing.

*   **Backend:** Create migrations for `pending_transactions`. Set up Laravel Horizon or a Redis queue worker to run the **`ProcessBankStatementJob`**, which passes the CSV to OpenAI/Anthropic APIs and prompts for structured JSON. Build APIs for uploading CSVs and managing pending transactions.
*   **Frontend:** Build a Settings page to save the LLM API Key, a file upload dropzone for the CSV, and a "Pending Review" table where users can approve or override AI-suggested split rules.

---

### Open TODOs
* [ ] **Hide unauthorized UI actions:** users must not see controls they cannot execute (backend already rejects). Example: on Members, users with the Member role still see Deactivate/Reset 2FA/Invite — gate those on Spatie permissions (e.g. `users`) or role so only admins see them.
* [x] **Fix/rework individual & manual split transactions:** Add Expense aligns with backend — `individual` = exactly one participant; `manual` = relative weights with live euro preview (not sum-to-amount). Recurring stays Equal/Proportional only (deferred).
* [ ] **SpaceSwitcher “Add space”:** currently a no-op UI item. Implement create/join flow gated by an env flag for **single-space vs multi-space** mode (default assumption: most users stay on a single space; multi-space is opt-in).
* [ ] **Notify before MCP keys expire:** MCP keys expire (90 days by default, 365 at most). Warn the key's owner ahead of time, for example 7 days and 1 day before, so an agent doesn't suddenly start failing with 401. Show it in the app (a banner on Settings → MCP keys, and a badge on keys expiring soon), and by email if notifications are configured. Include the key's name, its expiry date and a link to create a replacement. Reuse it for other expiring credentials later, such as OAuth grants if MCP OAuth is added.
* [ ] **Match recorded transfers in AI statement imports:** when a member records a transfer in Poruko (e.g. Bob sends Clara 10 €) and later imports a bank statement, the import should recognise the matching bank line (same amount, a date close to the recorded one, counterparty or reference pointing at the other member) and link it to the recorded transfer instead of proposing a new expense. A matched line confirms the transfer (and can auto-confirm a pending one if the space allows it). A recorded transfer with no matching line in a statement that covers its date is flagged as missing, so the members can check it. Needs the import to classify lines as internal transfers between members first.
* [ ] **MCP and WebMCP tools for transfers:** let agents record transfers through the same `RecordTransferAction` the web app uses. Each tool gets its own space flag and key scope, and every call goes to the MCP action log. Transfers into another member's account keep needing the recipient's confirmation when the space requires it. Transfers into the pool post immediately, so from an agent they should either wait for a person to confirm or sit behind a separate flag that is off by default.
* [ ] **Correct an entry in a settled month:** nothing can be recorded or moved into a settled cycle (it would never be settled and would block every later cycle). To fix an expense that was settled with the wrong amount, add a "correct" action that leaves the settled cycle alone and posts, in the first open cycle, a reversal of the original (the unused `reversal` transaction type) plus the corrected entry, both linked to the original. The next settlement then pays back the difference. Until then, members record the difference as a new entry in the open month. Decide who may correct (the payer, admins) and how the link shows in the transaction list.
