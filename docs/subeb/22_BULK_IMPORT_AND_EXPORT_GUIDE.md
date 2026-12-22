# Local import and export guide

Learners are admitted at /learners/bulk since 19 December 2026. The learner, learner-update and placement workbooks below are closed unless HQ opens them at /scope (allow_learner, allow_learner-update, allow_placement).

1. Sign in with registry.import and relevant creation or edit rights. Open a directory and expand Bulk import centre. Use the matching workbook. Data is the first sheet. Codes describes current references and organisations.
2. Enter plain text. Keep headers and order. Use YYYY-MM-DD dates and stable codes. For school creation unit_code identifies the LGEA. For staff it identifies the posting and for learners the school. Staff imports require a unique official number. Learner admission numbers are unique within school. Use the class_id key from Codes. Complete x_ fields required by the Configuration Centre.
3. Guardian and placement sheets require the learner's permanent identifier and current school. Do not add a second primary guardian. Contact updates are separate templates. Supply the exact identifier and unit. School updates repeat the school code. Blanks preserve existing values. Changed records must be previewed again.
4. Upload XLSX up to 2 MB and 500 data rows. Expanded size limit is 5 MB. Split larger workbooks. The reader loads the bounded sheet in memory. Formulas are rejected. A transaction simulates registration and rolls back. IDs may have gaps. Review the sample and download row errors. Correct errors locally and preview again.
5. Only the uploading account can confirm its batch within an hour. Confirmation rechecks headers and runs validation and authorisation again in groups of 50 within one transaction. The batch lock prevents replay. Completed payloads are erased. Use My recent batches to resume unexpired reviews. After interruption verify existing identifiers and batch state before retry. No worker or resumable background queue is provided.
6. Filter a directory before exporting. Both registry.report and registry.export must cover returned rows in addition to module view. Export limits are 5,000 rows in Excel and 500 in PDF. Default columns omit person contact information, date of birth, photos, documents and private fields. Treat every export as restricted. Excel values are explicit strings. PDF text is escaped.

Only synthetic QA files are permitted. The current workbook controls require further hostile-file review, malware scanning and retention automation before operational use.

## 5B operator amendment
Use a fresh template. After uploading, return to the batch link to review errors and confirm. Start php tools/import-worker.php for large jobs. Retry a failed chunk only after correcting its cause. Cancelling retains prior commits. See 27 for recovery. Narrow Excel registers to 5000 and PDFs to 500. Select an as-of date only for supported reports in 28.

## Phase 5C
Under Policy and hierarchy choose a scope, inspect Allow and Column policies and use an effective version. Check approval restrictions and the retention window before upload. Official staff numbers and learner admissions remain protected. A manager-confirm restriction requires reports.manage on the target, with the same officer confirming. It is not independent approval. Use 32 for workbooks and retry steps, 30 for benchmark methodology.
