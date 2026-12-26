# AQUORA-RPM-004 — Role and Permission Matrix
Version 1.2 | D12–D28, D125–D129

| Function | Admin | Collector | Treasurer | Meter Reader |
|---|---|---|---|---|
| Accounts/settings/audit | Manage/settings; audit read | None | None | None |
| Dashboard | Organization | Own collections | Financial | Reading progress |
| Concessionaires/classifications | Manage | Relevant read | Read | Read |
| Meter lifecycle | Authorize | None | Limited read | Limited read |
| Tariffs | Manage | None | Read | None |
| Readings/issues | Manage/override | None | Read | Record/report, prebill edit |
| Billing | Override/manage | Relevant read | Generate/manage | None |
| Payments/receipts | Override/manage | Record/reprint | Read/reprint | None |
| Remittance | Oversight | Submit own | Review | None |
| Reconciliation | Oversight, no self | Own status/respond | Verify/resolve | None |
| Financial reports | All | Own | All | None |
| Reading reports | All | None | Relevant | Own operations |
| Corrections | Review/authorize | Request | Request | Request |
| Refunds | Authorize | Request | Record actual disbursement | None |
| Own profile | Audited personal edits with reason | Request correction | Request correction | Request correction |

### Employee profile corrections · Member 1

- All employees keep self-service password changes. Employee number and assigned permissions remain protected.
- Staff may request a change to one field at a time (first, middle or last name, or contact number). Only middle name and contact number may be cleared. Require a reason and use the signed-in employee as the target. Staff see only their own profile requests.
- Allow only one pending request per employee and field. Rejection requires review notes. Approval does not change the profile. An administrator must execute separately, with the stored original value still matching. Preserve the request and audit history.
- Administrators may directly update permitted personal fields for themselves or another employee with a reason and audit entry. Email remains managed through User Management. Existing role, status, designation and self-management safeguards continue to apply.
- These rules concern employee profiles only. Other modules retain their own correction and execution rules.


Admin-only eligible permanent deletion, never issued financial/history/audit records. Reader may edit before billing with reason; tariff and bill drafts and remittance drafts have controlled CRUD. Admin override requires reason and audit; no self-reconciliation. All permissions enforced server-side, including record-level scope and direct requests. No public registration or self-delete. Single active designation for staff; historical actor designation retained. Admin creates accounts, temporary password changed on first login, inactive access denied, last active admin protected. Dashboards and navigation reflect permissions but are not security controls.
