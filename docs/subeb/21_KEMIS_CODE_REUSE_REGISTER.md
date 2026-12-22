# KEMIS reuse register

Read-only inspection in the parent project. Paths below are relative to that project. Adaptations are of patterns and selected logic. There is no runtime dependency on the original application.

| Inspected source | Adapted in portal | Replaced or excluded |
|---|---|---|
| Backend/StaffManagement/StaffManagementController, Models/User, backend/staff_management | First, middle and family name validation, staff fields and transactional registration in Education | Fixed designation choices, authentication-backed identities, school-only status and password presentation |
| Backend/LearnerManagement/LearnerManagementController index, universalSearch, bulkAdmitStore, promotion and getNextStudentId, RegisterNumberController, backend/student_management, AssignStudent | Grouped name or number predicates, optional class and status filters, admission and assignment separation | Last ID plus one, school/year IDs, direct user registration, mass removal and PIN generation |
| Backend/Guardian/GuardianController, Guardian, ParentStudent, ParentSchool, backend/guardian_management | School-scoped person links, many-to-many contact relationships and primary contact | Guardian authentication and phone-based exposure |
| Backend/SchoolSetup/SchoolSetupController, SchoolSetup, backend/schoolsetup/edit | Name, status, geography, contact and school-specific detail views | Commercial setup, fees and marketer relations |
| RoutineSetup/SchoolSessionController, SchoolClassesController, AssignSubjectController, SubjectController, SchoolClass, SchoolSession, AssignSubject, Subject, school_session, school_classes, subject and assign_subject Blade forms | Class and teacher selections, scoped class/session uniqueness, subject slots | Three fixed terms, proprietor comparisons, grading and billing |
| StudentMarksController, Imports/StudentMarksImport, learner bulk admission form | PhpSpreadsheet workbook handling, row numbers and error accumulation in Sheets | Marks columns, trusting IDs from worksheets and unrestricted workbook loading |
| Staff and guardian index JavaScript, learner index filters and class selectors | Server-side filters and labelled form controls | Client-only whole-list search, password copy and link modals |
| Portal PrivateImage, Publishing, Registry and browser.mjs | JPEG re-encoding, rights traversal, audit, approval and CDP helpers | Unrestricted storage, implicit trust in browser-provided keys |

No equivalent secure statewide transfer or permanent identity implementation was identified in the inspected paths. Export logic is a new allowlisted implementation using the installed spreadsheet and PDF packages.

## 5B continuation
Sheets retains the previously adapted spreadsheet workflow and existing PDF rendering pipeline. Phase 5B adds metadata, effective-date logic, encrypted batch processing and output inspection in portal. No new dependency on KEMIS runtime tables, credentials or billing.

## Phase 5C
The existing Education, EducationAdmin, RegistryReports, Sheets, Blade and storage paths were extended in place. Prior KEMIS spreadsheet and profile adaptations remain. The effective-date reconstruction, queue policy checks and scheduled moves are portal code. No new KEMIS controller, schema or external service was imported.

## Phases 6 to 14
Read-only inspection of the parent KEMIS application. Patterns were adapted and no runtime dependency was added.

| Inspected KEMIS source | Adapted in portal | Replaced or excluded |
|---|---|---|
| Models GradeMark, ContinuousAssessment, StudentMark, Affective, Psychomotor, TeacherComment, PromotionComment, Result, ResultSetup. Marks and PublishResults controllers. Exports marks | Grade bands, component marks, behaviour ratings, teacher and head comments, publish step and Excel templates in Results | Per-school fixed tables of grade marks, floating-point totals, multiple parallel mark tables, publication without approval |
| QuestionBank, Question, Answer, Quiz, AssignQuiz, Helpers/ExamHelper, E_Exams controllers | Question bank, test assignment to a class, auto-marking, attempts in Cbt | Client-trusted timing, answer keys in pages, a fixed A to F grade function |
| LearnerAttendance (times present per term) | Concept of learner attendance by class and term | Term totals were replaced by daily registers with statuses |
| No equivalent identity card, store, inspection, e-library, e-learning, scheme or diary module was found | New portal code | Not applicable |
