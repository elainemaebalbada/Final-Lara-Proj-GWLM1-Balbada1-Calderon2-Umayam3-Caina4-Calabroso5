# AQUORA-RPM-004 — Role and Permission Matrix
Version 1.1 | D12–D28, D125–D129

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
| Own profile | Restricted edit | Restricted edit | Restricted edit | Restricted edit |

Admin-only eligible permanent deletion, never issued financial/history/audit records. Reader may edit before billing with reason; tariff and bill drafts and remittance drafts have controlled CRUD. Admin override requires reason and audit; no self-reconciliation. All permissions enforced server-side, including record-level scope and direct requests. No public registration or self-delete. Single active designation for staff; historical actor designation retained. Admin creates accounts, temporary password changed on first login, inactive access denied, last active admin protected. Dashboards and navigation reflect permissions but are not security controls.
