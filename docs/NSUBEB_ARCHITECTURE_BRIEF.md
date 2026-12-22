# NSUBEB EDUCATION MANAGEMENT INFORMATION SYSTEM

## Academic Architecture Correction, Centralised Curriculum Management, School Administration and Statewide Educational Intelligence

### Project directory

C:\xampp\htdocs\NSUBEB\NSUBEB

The above directory contains my original private KEMIS school management system and the existing NSUBEB application.

The active NSUBEB application is reportedly inside portal/.

Verify the actual directory structure.

I am not satisfied that the current implementation adequately reflects how I expect a statewide Education Management Information System to operate.

Some modules may have been implemented individually without sufficiently integrating the academic structure, school administration, curriculum management, learner progression and educational statistics.

I need you to inspect the existing implementation and correct these issues.

Do not restart the project.

Do not unnecessarily rebuild working modules.

Do not remove existing contracted functionality.

Use the original KEMIS application as a functional reference for school-level operations, while extending its capabilities to statewide education administration.

The requirements in this prompt take precedence over any conflicting academic architecture in earlier instructions.

All other previously agreed functional, security and dynamic configuration requirements remain applicable.

## 1. Fundamental objective

NSUBEB is a statewide Education Management Information System, not merely a collection of school management modules.

The system must provide a central source of reliable educational information for:

- SUBEB Headquarters.
- Local Government Education Authorities.
- Individual schools.
- School administrators.
- Teachers.
- Other authorised staff.
- Learners.

Headquarters must establish educational standards, academic structures, curriculum requirements and administrative policies.

Schools implement these standards and generate operational educational data.

LGEAs supervise and monitor schools within their assigned jurisdictions.

Headquarters uses the resulting information for educational planning, administration, monitoring, evaluation and decision-making.

The entire application must operate as one integrated system.

## 2. Inspect the original KEMIS application

Before making architectural changes, inspect the original KEMIS source code.

Review how KEMIS implements:

- School setup.
- Academic sessions.
- Terms.
- Class creation.
- Class arms.
- Subject management.
- Subject assignment to classes.
- Teacher assignment.
- Learner admission.
- Bulk learner admission.
- Learner ID authentication.
- Learner class placement.
- Learner promotion.
- Attendance.
- Continuous assessment.
- Examination scores.
- Result publication.
- Individual report cards.
- Class marksheets.
- Bulk result printing.
- Sessional cumulative results.
- CBT practice.
- Formal CBT examinations.
- Staff and learner dashboards.

Inspect actual controllers, models, routes, relationships, migrations, Blade templates and supporting JavaScript.

Do not simply inspect filenames.

Identify how the existing KEMIS school-level workflow can be adapted to the NSUBEB statewide architecture.

Do not copy insecure legacy functionality.

Do not connect to the production KEMIS database or import real KEMIS customer information.

Update the KEMIS Code Reuse Register.

## 3. Permanent dynamic configuration principle

Everything that can reasonably be dynamic must be dynamic.

This applies to all:

- Parent groups.
- Categories.
- Subcategories.
- Organisational types.
- Education levels.
- Class levels.
- Class arms.
- Subjects.
- Subject groups.
- Curriculum structures.
- Schemes of work.
- Academic sessions.
- Terms.
- Assessment components.
- Grading systems.
- Employment classifications.
- Roles.
- Permissions.
- Reporting periods.
- Statistical classifications.
- Templates.
- Workflows.
- Institutional settings.

Initial values may be seeded.

However, operational configurations must not require source-code changes.

Authorised administrators must be able to manage them through the portal.

Preserve protected security logic, calculation algorithms, historical integrity, database constraints and validated workflow semantics.

Do not allow arbitrary executable code or SQL through configuration interfaces.

Retain this principle in AGENTS.md, CLAUDE.md and the Dynamic Configuration Standard.

## 4. Correct administrative hierarchy

The initial administrative hierarchy should accommodate:

### Headquarters EMIS

Responsible for:

- Statewide academic standards.
- Education level configuration.
- Class level configuration.
- Central subject catalogue.
- Curriculum management.
- Schemes of work.
- Academic sessions.
- Academic terms.
- Assessment policies.
- Grading systems.
- Institutional policies.
- Role and permission management.
- School and LGEA oversight.
- Statewide statistics.
- Educational planning.
- Monitoring and evaluation.

### LGEA / LEA EMIS

Responsible for authorised:

- School supervision.
- School data verification.
- Staff monitoring.
- Learner monitoring.
- Academic implementation monitoring.
- Attendance monitoring.
- Curriculum coverage monitoring.
- Inspection.
- Jurisdictional educational statistics.
- Data submission review.
- Reporting to headquarters.

### School EMIS

Responsible for authorised:

- School academic setup.
- Selection of approved class levels.
- Creation of class arms.
- Selection of approved subjects for classes.
- Staff assignment.
- Learner admission.
- Bulk learner admission.
- Learner class placement.
- Attendance.
- Assessment.
- Results.
- CBT.
- Academic progression.
- School-level statistics.
- Other school operational modules.

### Staff access

Examples include:

- Principal.
- Head Teacher.
- ICT Staff.
- Class Teacher.
- Subject Teacher.
- Examination Officer.
- Attendance Officer.
- Librarian.
- Store Officer.
- Other authorised staff.

### Learner access

Learners access their own approved educational services.

All these roles and access classifications must remain dynamic.

Do not hardcode authorisation decisions around role names.

## 5. Headquarters-controlled education levels

Headquarters must maintain the statewide education level catalogue.

Initial examples may include:

- Early Childhood Care and Development Education.
- Nursery.
- Primary Education.
- Junior Secondary Education.

These are examples, not permanent hardcoded classifications.

Support dynamic parent groups, education levels and applicable classifications.

Headquarters must be able to:

- Create education levels.
- Edit education levels.
- Configure display ordering.
- Configure relationships between education levels.
- Archive obsolete levels.
- Configure applicable class levels.
- Define supported progression relationships.

Schools should select the approved education levels they offer.

A school should not independently create a competing statewide education level without appropriate authorisation.

## 6. Headquarters-controlled class level catalogue

Headquarters must maintain the approved statewide class level catalogue.

Initial examples include:

- Primary 1.
- Primary 2.
- Primary 3.
- Primary 4.
- Primary 5.
- Primary 6.
- JSS 1.
- JSS 2.
- JSS 3.

Support other approved class levels dynamically.

Each class level should have appropriate relationships to:

- Education level.
- Class code.
- Display name.
- Display order.
- Progression order.
- Applicable curriculum.
- Applicable assessment policies.
- Applicable age expectations where approved.
- Active or archived status.

Schools select the approved class levels they offer.

Do not require each school to independently recreate Primary 1, Primary 2, JSS 1 and other statewide class levels.

The statewide class level must have a stable identifier.

All school-level class offerings must reference that identifier.

This is essential for statewide aggregation.

## 7. Distinguish class levels, school classes and class arms

This is a mandatory architectural correction.

The system must distinguish three concepts.

### A. Statewide class level

Example: Primary 1.

Created and managed by headquarters.

### B. School class offering

Example: Primary 1 offered by Demonstration Primary School during the 2026/2027 academic session.

This references the statewide Primary 1 class level.

### C. Class arm

Examples:

- Primary 1A.
- Primary 1B.
- Primary 1C.
- Primary 1D.

These are operational groups within the school's Primary 1 class offering.

A school may have one arm or multiple arms for a particular class level.

Arm names must be dynamic.

Schools may use letters, numbers, names or other approved naming conventions.

Do not assume that every school uses A, B and C.

Do not create Primary 1A and Primary 1B as unrelated statewide class levels.

They must both belong to the same school Primary 1 class offering and reference the same statewide Primary 1 class level.

This distinction is mandatory.

## 8. School academic setup workflow

Provide a clear and intuitive school academic setup process.

An authorised school administrator should be able to:

1. Select the applicable academic session.
2. Select the education levels offered by the school.
3. Select approved class levels offered by the school.
4. Create one or more arms for each selected class.
5. Select approved subjects for each class.
6. Assign appropriate class teachers.
7. Assign subject teachers.
8. Configure authorised class-level operational settings.
9. Admit or assign learners.
10. Review the school's academic structure.

Provide an appropriate setup wizard or similarly intuitive interface.

The school should not need to navigate numerous unrelated configuration pages merely to establish its academic structure.

Provide an academic setup summary showing:

- Education levels offered.
- Class levels offered.
- Number of arms per class.
- Subjects assigned to each class.
- Class teachers.
- Subject teachers.
- Learner population.
- Missing academic setup requirements.

Allow authorised schools to copy appropriate academic setup configurations from a previous session.

Copying academic setup must not copy previous learners, scores, attendance or published results as new records.

## 9. Class arm management

Each school must be able to create and manage arms for its approved class offerings.

For example:

Primary 1:

- Primary 1A.
- Primary 1B.
- Primary 1C.

Primary 2:

- Primary 2A.
- Primary 2B.

JSS 1:

- JSS 1A.
- JSS 1B.
- JSS 1C.
- JSS 1D.

Support appropriate configurable arm information:

- Arm name.
- Arm code.
- Academic session.
- Parent school class.
- Assigned class teacher.
- Additional authorised teachers.
- Classroom where applicable.
- Approved capacity where applicable.
- Active or archived status.

Provide class arm statistics automatically.

Include:

- Total learners.
- Male learners.
- Female learners.
- Other approved or unreported demographic classifications where applicable.
- Age distribution.
- New admissions.
- Returning learners.
- Repeaters.
- Transferred learners.
- Attendance.
- Academic performance.
- Class teacher.
- Available capacity where configured.

Prevent a learner from having conflicting active primary class placements.

Preserve previous class arm assignments when learners change arms or academic sessions.

## 10. Centralised subject catalogue

All official school subjects must be created and managed at headquarters level.

This is a mandatory requirement.

Headquarters should maintain a central approved subject catalogue.

Initial examples may include:

- Mathematics.
- English Language.
- Basic Science.
- Basic Technology.
- Social Studies.
- Civic Education.
- Agricultural Science.
- Cultural and Creative Arts.
- Other approved subjects.

These are examples only.

Do not hardcode the subject list.

Support dynamic:

- Subject groups.
- Subject categories.
- Subject subcategories.
- Subject codes.
- Subject names.
- Subject descriptions.
- Applicable education levels.
- Applicable class levels.
- Curriculum versions.
- Compulsory or optional classifications.
- Active or archived statuses.

Headquarters must determine which subjects are approved for which education levels and class levels.

A subject may be approved for multiple class levels.

Use appropriate relationships rather than duplicating the subject unnecessarily.

A school must not independently create another statewide Mathematics subject.

Schools select approved subjects from the central catalogue.

Where a school requires an additional subject, provide an appropriate request and approval process if authorised.

Headquarters remains the authority responsible for approving official subjects.

## 11. School subject selection

Each school must be able to select the subjects offered by each class.

For example:

Headquarters has approved twelve subjects for Primary 1.

A school selects the ten applicable subjects it offers to Primary 1, subject to mandatory curriculum requirements.

The school may select a different approved subject combination for Primary 2 or JSS 1.

Provide an intuitive subject selection interface.

The interface should display:

- Available approved subjects.
- Applicable class level.
- Compulsory subjects.
- Optional subjects.
- Selected subjects.
- Subject teachers.
- Applicable scheme of work.
- Applicable assessment configuration.

Allow bulk selection of subjects.

Allow authorised copying of subject selections between compatible classes and academic sessions.

Prevent selection of unapproved subjects.

Prevent removal of compulsory subjects where headquarters policy prohibits it.

Preserve historical subject selections.

Do not delete historical academic records when a subject is removed from a future academic offering.

## 12. Class subjects and arm-level variations

By default, subject selection should operate at the school class level.

For example, Mathematics selected for Primary 1 should apply to Primary 1A, Primary 1B and Primary 1C.

Do not require school administrators to repeatedly select the same subjects for every arm.

However, support authorised arm-level or learner-level subject variations where educational policies permit them.

This may be relevant for:

- Optional subjects.
- Religious education alternatives.
- Approved language options.
- Other approved curriculum arrangements.

Use explicit subject assignment relationships.

Do not assume that every learner necessarily offers every subject.

The result system must use the subjects actually assigned to the applicable learner or class.

## 13. Headquarters-controlled schemes of work

All official schemes of work must originate from headquarters.

This is a mandatory requirement.

Headquarters must be able to create, manage, approve and publish schemes of work for approved subjects.

A scheme of work must have appropriate relationships to:

- Curriculum version.
- Education level.
- Class level.
- Subject.
- Academic session or applicable effective period.
- Academic term.
- Week or instructional sequence.
- Learning objectives.
- Topics.
- Subtopics.
- Recommended activities.
- Teaching resources.
- Assessment guidance.

These fields and sections should be configurable through the existing template infrastructure where appropriate.

Provide support for:

- Draft schemes.
- Review.
- Approval.
- Publication.
- Versioning.
- Duplication.
- Archival.
- Effective dates.
- Historical preservation.

Allow schemes to be reused across sessions where approved.

Do not require headquarters to recreate identical schemes unnecessarily.

Support appropriate spreadsheet or structured document import where practical.

Schools should automatically receive the applicable approved scheme of work when they select an approved subject for a class.

For example:

A school selects Mathematics for Primary 3.

The system should automatically identify the applicable headquarters-approved Primary 3 Mathematics scheme for the current academic term and curriculum version.

Do not require the school to manually recreate that scheme.

## 14. School and teacher access to schemes of work

Teachers must be able to access the applicable approved scheme of work for their assigned classes and subjects.

Provide appropriate views showing:

- Academic session.
- Academic term.
- Subject.
- Class level.
- Week.
- Topic.
- Learning objectives.
- Recommended activities.
- Coverage status.

Schools must not silently modify the official headquarters scheme.

Where headquarters permits local adaptation, preserve the original scheme and create a separately identifiable approved adaptation.

Local adaptations must not overwrite the official statewide curriculum.

Record who made an adaptation and why.

Headquarters and LGEAs should be able to monitor curriculum implementation.

## 15. Integration of schemes of work, lesson notes and e-diary

These modules must operate together.

The intended workflow is:

1. Headquarters creates and publishes the official scheme of work.
2. A school selects the approved subject for a class.
3. The appropriate teacher is assigned.
4. The teacher accesses the applicable weekly scheme.
5. The teacher prepares a lesson note using the relevant scheme content.
6. The lesson note is reviewed or approved where required.
7. The teacher records the lesson actually delivered in the e-diary.
8. The system updates appropriate curriculum coverage statistics.
9. School administrators monitor implementation.
10. LGEAs and headquarters monitor curriculum coverage across schools.

Do not build three disconnected data-entry systems.

Reuse existing information.

Prefill lesson notes from the applicable scheme of work where appropriate.

Allow teachers to record:

- Date taught.
- Class and arm.
- Subject.
- Applicable scheme topic.
- Lesson note.
- Content covered.
- Content outstanding.
- Reason for incomplete coverage.
- Approved supporting information.

Headquarters should be able to determine which schools are implementing the approved curriculum and which schools require intervention.

## 16. Academic sessions and Nigerian school terms

Headquarters controls the academic calendar.

Seed the standard Nigerian three-term structure:

- First Term.
- Second Term.
- Third Term.

Academic sessions should support names such as 2026/2027.

Support dynamically configured:

- Academic session names.
- Term names.
- Term order.
- For each term: the vacation date, the date the next term resumes, and the number of times school opened.

A session has only a name (for example 2026/2027). A term has only the three items above; the system works out internally that a term runs from the previous term's resumption date to its own vacation date.
- Teaching weeks.
- Working days.
- Holidays.
- Examination periods.
- Vacation dates.
- Resumption dates.
- Reporting periods.

Schools should operate within the approved academic calendar.

Allow authorised local exceptions only where headquarters permits them.

Preserve all historical academic sessions and terms.

Do not overwrite previous academic records when a new session starts.

## 17. Staff assignment

Staff identities must remain separate from teaching assignments.

Support appropriate assignments for:

- School.
- Academic session.
- Class level.
- School class offering.
- Class arm.
- Subject.
- Class teacher responsibilities.
- Subject teacher responsibilities.
- Administrative responsibilities.

A teacher may teach Mathematics in multiple arms.

A teacher may teach multiple approved subjects where authorised.

A class teacher may be responsible for a particular arm.

For example:

- Teacher A is the class teacher of Primary 1A.
- Teacher B teaches Mathematics in Primary 1A, 1B and 1C.
- Teacher C teaches English Language in Primary 1A and 1B.

Do not create duplicate staff identities for multiple assignments.

Headquarters must be able to obtain staffing statistics without incorrectly counting one teacher multiple times.

Provide appropriate statistics for teaching assignments and workload separately from unique staff counts.

## 18. Learner admission and authentication

Every learner must have a permanent statewide learner ID.

Every learner must be provided with an appropriate learner portal account.

Learners must be able to log in using their learner ID and password.

Do not require email addresses or personal telephone numbers for every learner.

Support secure initial password setup, activation and authorised password reset.

Never store recoverable plaintext passwords.

Support individual and bulk learner admission.

During admission, assign the learner to:

- School.
- Academic session.
- Education level.
- Approved class level.
- School class offering.
- Class arm.

The admission process should be straightforward.

Review the existing KEMIS admission workflow and adapt suitable functionality.

Bulk admission must support Excel templates, validation, duplicate detection, preview, confirmation, secure account creation, progress monitoring and recovery.

A learner's permanent identity must remain unchanged when the learner changes school, class, arm or academic session.

## 19. Learner progression between sessions

Provide proper session-to-session progression.

Support individual and bulk progression.

Include:

- Promotion.
- Repetition.
- Transfer.
- Withdrawal.
- Completion.
- Graduation.
- Confirmed dropout.
- Temporary interruption.
- Re-enrolment.
- Pending progression.
- Other approved classifications.

Maintain historical school, class and arm placements.

For example:

2025/2026:

Primary 1A.

2026/2027:

Primary 2B.

2027/2028:

Primary 3A.

All records must reference the same permanent learner identity.

If the learner repeats Primary 2, preserve the two separate academic session placements.

Do not overwrite the earlier record.

Do not automatically classify a learner who has not returned as a confirmed dropout.

Support appropriate verification of dropout, transfer and withdrawal classifications.

These records are essential for accurate educational statistics.

## 20. Mandatory school-level statistics

Every school dashboard must provide useful academic and demographic statistics.

For each academic session, show appropriate:

- Total learners.
- Total male learners.
- Total female learners.
- Other approved or unreported demographic classifications where applicable.
- Total staff.
- Total teaching staff.
- Total non-teaching staff.
- Education levels offered.
- Class levels offered.
- Total class arms.
- Total subjects offered.
- New admissions.
- Returning learners.
- Repeaters.
- Promoted learners.
- Transfers.
- Confirmed dropouts.
- Age distributions.
- Attendance.
- Academic performance.

Provide drill-down from the school to education level, class and arm.

For example, if Primary 1 has four arms:

Primary 1A:

22 male, 18 female, total 40.

Primary 1B:

19 male, 21 female, total 40.

Primary 1C:

24 male, 16 female, total 40.

Primary 1D:

20 male, 20 female, total 40.

The system must automatically report:

- Primary 1 arms: 4.
- Primary 1 male learners: 85.
- Primary 1 female learners: 75.
- Primary 1 total learners: 160.

These figures must be calculated from actual learner placements.

Do not require administrators to manually enter these totals.

## 21. Mandatory class-level statistics

For each school class level, aggregate information across all its arms.

For example, Primary 1 statistics must include Primary 1A, Primary 1B, Primary 1C and every other applicable arm.

Provide:

- Number of arms.
- Total learners.
- Male learners.
- Female learners.
- Gender distribution percentages.
- Age distribution.
- Learners by age and gender.
- New admissions.
- Returning learners.
- Repeaters.
- Promoted learners.
- Transfers.
- Confirmed dropouts.
- Attendance.
- Subject offerings.
- Assigned teachers.
- Class capacity where available.
- Average learners per arm.
- Academic performance.

Provide an arm-by-arm breakdown.

Allow authorised users to click a statistic and obtain the applicable detailed records.

Ensure the class-level totals reconcile with the sum of its mutually exclusive active arm populations.

## 22. Mandatory LGEA statistics

An LGEA administrator must be able to obtain statistics across all authorised schools within the assigned jurisdiction.

For each approved class level, provide:

- Number of schools offering the class.
- Number of class offerings.
- Total number of arms.
- Total learners.
- Total male learners.
- Total female learners.
- Other approved or unreported demographic classifications where applicable.
- Age distributions.
- Repeaters.
- Promoted learners.
- Transfers.
- Confirmed dropouts.
- New admissions.
- Returning learners.
- Average class arm size.
- Teacher distribution.
- Subject offerings.
- Attendance.
- Academic performance.

For example, the LGEA should be able to determine:

- How many schools offer JSS 1.
- How many JSS 1 arms exist across those schools.
- How many male learners are in JSS 1 across all schools and arms.
- How many female learners are in JSS 1.
- How many learners are repeating JSS 1.
- How many JSS 1 learners are above the approved age-for-grade range.
- Which schools have overcrowded arms.
- Which schools have insufficient teachers.
- Which schools have incomplete data.

Provide drill-down from the LGEA to individual schools, classes and arms.

## 23. Mandatory headquarters statistics

Headquarters must have comprehensive statewide educational intelligence.

The dashboard must support comparisons across all LGEAs.

Provide a statewide class structure and enrolment report with appropriate columns such as:

- Education level.
- Class level.
- Number of LGEAs offering the class.
- Number of schools offering the class.
- Number of school class offerings.
- Number of class arms.
- Male learners.
- Female learners.
- Other approved or unreported classifications where applicable.
- Total learners.
- Average learners per arm.
- Repeaters.
- Confirmed dropouts.
- Assigned teachers.

These report columns should be configurable.

Headquarters must be able to select a class such as Primary 1 and obtain its statewide population across every school and every arm.

Headquarters must also be able to compare Primary 1 enrolment between LGEAs.

Provide a comparative LGEA report with appropriate rows and columns.

For example:

LGEA, schools offering Primary 1, Primary 1 arms, male learners, female learners, total learners, repeaters and confirmed dropouts.

Allow authorised drill-down into the underlying school-level information.

Do not simply provide a dashboard containing a few general summary cards.

The system must support actual educational planning and analysis.

## 24. Age and gender distributions

Age and gender analysis is a mandatory requirement.

Provide appropriate distributions at:

- Statewide level.
- LGEA level.
- School level.
- Education level.
- Class level.
- Class arm level.

Support cross-tabulated reporting.

For example:

Primary 1 learners by age and gender.

JSS 1 learners by age and gender.

Primary 1 learners by LGEA, age and gender.

All age bands must be configurable.

Support approved age-for-grade expectations.

Calculate age using the applicable reporting reference date.

Do not use the learner's current age when generating historical reports.

Clearly identify missing or invalid dates of birth.

Do not fabricate missing demographic information.

Provide appropriate privacy controls for detailed learner information and small-group statistics.

## 25. Progression, repetition and dropout statistics

Provide meaningful statistics for:

- Promotion.
- Repetition.
- Retention.
- Transfer.
- Withdrawal.
- Completion.
- Graduation.
- Confirmed dropout.
- Re-enrolment.
- Pending progression.

Support analysis by:

- Academic session.
- LGEA.
- School.
- Education level.
- Class level.
- Gender.
- Age band.

Clearly define each indicator.

Do not count transfers as dropouts.

Do not classify incomplete progression records as confirmed dropouts.

Distinguish unique learners from events.

Provide appropriate denominators for repetition, promotion, retention and dropout rates.

Where data is insufficient to calculate a reliable rate, report it as unavailable rather than fabricating a value.

## 26. Historical and periodic educational reporting

Support:

- Academic session reports.
- First Term reports.
- Second Term reports.
- Third Term reports.
- Weekly reports where appropriate.
- Monthly reports.
- Quarterly reports.
- Half-yearly or biannual reports.
- Annual reports.
- Multi-session comparisons.
- Custom date ranges.
- Historical as-of-date reports.

Headquarters should be able to compare:

- Primary 1 enrolment in 2025/2026 against 2026/2027.
- JSS 1 gender distribution across several sessions.
- Repetition rates across LGEAs.
- Dropout trends over multiple sessions.
- Growth in the number of class arms.
- Teacher deployment trends.
- Changes in average class size.

Use appropriate historical records and effective dates.

Preserve historical school jurisdiction relationships.

Distinguish calendar-year reporting from academic-session reporting.

Do not add multiple population snapshots together and incorrectly describe them as unique annual enrolment.

## 27. Educational planning and resource indicators

Use the integrated academic structure to support planning.

Provide appropriate indicators for:

- Learners per class arm.
- Average class size.
- Teacher-to-learner ratios.
- Number of class teachers.
- Subject teacher availability.
- Class arms without assigned teachers.
- Subjects without assigned teachers.
- Overcrowded class arms.
- Classroom requirements.
- Furniture requirements.
- Textbook requirements.
- Curriculum coverage.
- School attendance.
- Inspection findings.
- Educational resource availability.

Where approved planning thresholds are needed, make them dynamically configurable.

For example, headquarters may establish an approved maximum class size or staffing target.

Do not invent official thresholds.

Do not display fabricated resource shortages when the required underlying data has not been collected.

## 28. Dynamic assessment configuration

Headquarters must be able to establish approved assessment policies.

Support:

- One CA plus examination.
- Two CAs plus examination.
- Three CAs plus examination.
- Four CAs plus examination.
- Five CAs plus examination.
- Six CAs plus examination.
- Seven CAs plus examination.
- Eight CAs plus examination.

Support additional approved assessment components where appropriate.

Configure:

- Assessment names.
- Component order.
- Maximum marks.
- Weights.
- Examination maximum marks.
- Examination weight.
- Grading systems.
- Applicable education levels.
- Applicable class levels.
- Applicable subjects.
- Applicable academic sessions and terms.
- Missing-score policies.
- Absence policies.

Schools should use the approved assessment configurations applicable to their classes.

Allow school-level configuration choices only where headquarters permits them.

Use one authoritative result calculation service.

Do not implement eight different calculation engines.

Preserve historical assessment policy versions.

## 29. Result entry, approval and publication

Result entry must follow actual school academic assignments.

Teachers should enter scores only for their authorised classes, arms and subjects.

Provide individual score entry, class-wide score entry and Excel score upload.

Support appropriate result review, approval, correction and publication workflows.

Headquarters determines which roles may:

- Enter scores.
- Edit scores.
- Review scores.
- Approve results.
- Publish results.
- Withdraw published results.
- Print reports.
- Export results.

Learners must not access unpublished reports.

Enforce publication restrictions on all learner-facing routes, dashboards, APIs and PDF downloads.

Preserve published result versions.

Support individual, class, arm and whole-school publication where authorised.

## 30. Professional KEMIS-style learner reports

Inspect the actual report templates in the original KEMIS source code.

NSUBEB learner reports must match or exceed their functional and visual quality.

Support configurable:

- School branding.
- Learner photograph.
- Learner ID.
- Academic session.
- Academic term.
- Class and arm.
- Subject names.
- Dynamic CA columns.
- Examination score.
- Total.
- Grade.
- Remarks.
- Class highest.
- Class lowest.
- Class average.
- Overall average.
- Position where approved.
- Grade distribution chart.
- Best subject.
- Focus area.
- Affective assessment.
- Psychomotor assessment.
- Behavioural assessment.
- Attendance.
- Teacher comments.
- Head Teacher or Principal comments.
- Promotion status.
- Vacation date.
- Resumption date.
- Approved signatories.

Where class performance statistics or positions are displayed, make the applicable comparison population clear.

Support comparison across the learner's arm or the whole school class level according to the approved reporting policy.

Use one authoritative calculation service.

Distinguish zero scores, missing scores and absences.

The default report design should fit one learner's report on one A4 page while remaining legible.

Support individual, class arm, entire class level and whole-school report generation.

For example:

- Print one learner's report.
- Print all Primary 1A reports.
- Print all Primary 1 reports across every arm.
- Print all reports for the entire school.

Support class marksheets, broadsheets, Excel exports and sessional cumulative reports.

Generate actual sample PDFs for visual inspection.

## 31. CBT practice and formal examinations

Maintain two distinct CBT modes.

### Practice CBT

Learners may initiate approved practice exercises.

Practice scores must not become official assessment records.

Provide appropriate feedback and corrections.

Do not allow practice attempts to alter official CA or examination scores.

### Formal CBT

Schools create authorised formal examinations.

Use approved subjects, class levels, class offerings and eligible learner assignments.

Support scheduling, duration, question banks, automatic marking and approved score transfer.

Formal CBT scores must be recorded.

Allow authorised mapping to an applicable dynamic assessment component.

Prevent duplicate score transfers.

Keep correct answers on the server during formal examinations.

Formal examination results must remain subject to approved review and publication policies.

## 32. Attendance integration

Attendance must use actual learner class and arm placements.

Provide appropriate daily attendance registers for each class arm.

Support staff attendance.

Aggregate attendance across:

- Class arm.
- Class level.
- School.
- LGEA.
- Statewide level.

Support daily, weekly, monthly, termly and sessional reports.

Distinguish missing registers from recorded absences.

Use actual attendance data in learner academic reports.

Do not require teachers to manually re-enter attendance totals when generating report cards.

## 33. Dynamic roles and permissions

Headquarters must have a comprehensive role and permission management interface.

Support creation and management of roles and access levels.

Headquarters should be able to determine what each role can do.

Provide grouped permissions for:

- Organisation management.
- School management.
- Academic configuration.
- Education levels.
- Class levels.
- Class arms.
- Subject catalogue.
- School subject selection.
- Schemes of work.
- Staff management.
- Learner admission.
- Bulk admission.
- Learner account management.
- Progression.
- Attendance.
- Assessment.
- Result approval.
- Result publication.
- CBT.
- E-diary.
- Lesson notes.
- Library.
- E-learning.
- Inventory.
- Inspection.
- Statistics.
- Reporting.
- Exports.
- Other supported capabilities.

Respect jurisdiction and assignment boundaries.

School administrators must not automatically receive statewide configuration permissions.

LGEA administrators must not automatically receive access to other LGEAs.

Teachers must not access unauthorised classes or subjects.

Learners must not access another learner's information.

Enforce all permissions on the server.

Do not rely solely on menu visibility.

## 34. Redesign administrative navigation where necessary

The existing application should be intuitive.

I should not have to understand its internal database architecture to operate it.

Provide clear role-appropriate navigation.

### Headquarters navigation should include appropriate sections for:

- Statewide overview.
- LGEAs.
- Schools.
- Staff registry.
- Learner registry.
- Academic configuration.
- Education levels and classes.
- Subjects and curriculum.
- Schemes of work.
- Academic sessions and terms.
- Assessment policies.
- Educational intelligence.
- Inspection.
- Resources.
- Roles and permissions.
- Configuration.

### School navigation should include appropriate sections for:

- School overview.
- Academic setup.
- Classes and arms.
- Subjects.
- Teachers and assignments.
- Learner admission.
- Learner directory.
- Progression.
- Attendance.
- Results.
- CBT.
- Schemes of work.
- Lesson notes.
- E-diary.
- Identity cards.
- Library.
- Inventory.
- Reports.

### Teacher navigation should include appropriate sections for:

- Assigned classes.
- Assigned subjects.
- Schemes of work.
- Lesson notes.
- E-diary.
- Attendance.
- Score entry.
- CBT.
- Other authorised operations.

### Learner navigation should include appropriate sections for:

- Profile.
- Published results.
- Digital identity card.
- Attendance.
- CBT practice.
- Assigned examinations.
- E-learning.
- E-library.
- Approved notices.

These are suggested organisational structures, not fixed permission assumptions.

Preserve the approved public website.

Improve the administrative interface where necessary.

Avoid excessive dashboard cards, confusing navigation and disconnected configuration pages.

## 35. Provide a practical school administration workflow

Create a complete synthetic demonstration school.

Demonstrate the following workflow:

1. Headquarters creates an education level.
2. Headquarters creates approved class levels.
3. Headquarters creates approved subjects.
4. Headquarters assigns subjects to applicable class levels.
5. Headquarters creates and publishes schemes of work.
6. Headquarters establishes the academic session and three terms.
7. Headquarters establishes an approved assessment policy.
8. Headquarters creates or approves a school.
9. Headquarters assigns the appropriate LGEA.
10. Headquarters grants appropriate school permissions.
11. The school selects the education levels it offers.
12. The school selects its approved class levels.
13. The school creates multiple class arms.
14. The school selects approved subjects for each class.
15. The school assigns class teachers and subject teachers.
16. The school admits learners in bulk.
17. Learner accounts and permanent IDs are created.
18. Teachers access the approved schemes of work.
19. Teachers prepare lesson notes.
20. Teachers record lessons in the e-diary.
21. Teachers record attendance.
22. Teachers enter assessment scores.
23. Learners participate in practice and formal CBT.
24. Authorised officers review and publish results.
25. Learners log in and access published reports.
26. The school prints individual, class arm, class-wide and whole-school reports.
27. Learners progress into a new academic session.
28. The system preserves historical records.
29. The LGEA reviews school statistics.
30. Headquarters obtains accurate statewide educational statistics.

The above workflow must operate as one integrated process.

Do not merely create independent pages that cannot support this complete workflow.

## 36. Required synthetic statistical acceptance dataset

Create an isolated synthetic dataset for verifying aggregation.

Use at least two synthetic LGEAs, multiple schools, multiple class levels, multiple arms and two academic sessions.

Include known populations with independently calculated expected totals.

For example:

One synthetic school has Primary 1A, Primary 1B, Primary 1C and Primary 1D.

Primary 1A: 22 male and 18 female.

Primary 1B: 19 male and 21 female.

Primary 1C: 24 male and 16 female.

Primary 1D: 20 male and 20 female.

Expected results:

- Primary 1 arms: 4.
- Male learners: 85.
- Female learners: 75.
- Total learners: 160.

Create additional schools and LGEAs with independently calculated expected totals.

Include scenarios involving:

- Different numbers of arms.
- Schools offering different class levels.
- Empty active arms.
- Archived arms.
- Transferred learners.
- Learners changing arms.
- Repeaters.
- Promoted learners.
- Confirmed dropouts.
- Learners with missing demographic information.
- Historical academic sessions.
- Historical jurisdiction changes.

Verify that statewide class statistics reconcile with LGEA, school and arm statistics under equivalent reporting definitions.

Prevent duplicate counting.

Distinguish current population snapshots from historical event totals.

## 37. Database architecture review

Review the existing database architecture before introducing new tables.

The conceptual relationships should support:

- Statewide education levels.
- Statewide class levels.
- Central subject catalogue.
- Approved class-subject relationships.
- Curriculum versions.
- Headquarters schemes of work.
- School education level offerings.
- School class offerings.
- Session-specific class arms.
- School class-subject selections.
- Authorised arm-level subject variations.
- Teacher assignments.
- Permanent learner identities.
- Learner accounts.
- School enrolments.
- Historical class and arm placements.
- Progression events.
- Attendance records.
- Assessment records.
- Published result versions.

These are conceptual entities, not mandatory table names.

Reuse appropriate existing tables.

Do not duplicate working data structures unnecessarily.

Where the current architecture is incorrect, implement safe migrations and preserve existing records.

Do not destructively reset the database.

Preserve the dedicated development database and existing verified infrastructure.

Correct the previously reported migration tool false-success defect if it remains unresolved.

Verify migration status and backup restoration.

## 38. Testing and verification

Run the existing automated regression suite.

The last reported baseline was 61 tests and 1,757 assertions.

Discover the actual current baseline.

Preserve all existing working functionality.

Add meaningful tests covering:

- Headquarters creation of education levels.
- Headquarters creation of class levels.
- Central subject creation.
- Approved class-subject relationships.
- School class selection.
- School arm creation.
- School subject selection.
- Prevention of unauthorised subject creation.
- Headquarters scheme publication.
- Automatic scheme availability to schools.
- Teacher scheme access.
- Lesson note and diary integration.
- Learner bulk admission.
- Learner ID authentication.
- Learner class and arm assignment.
- Historical placements.
- Bulk progression.
- Repetition.
- Dropout classification.
- Class arm statistics.
- Class-level aggregation.
- Gender distributions.
- Age distributions.
- LGEA aggregation.
- Statewide aggregation.
- Historical reporting.
- Biannual reporting.
- Subject teacher assignment.
- Attendance aggregation.
- Dynamic CA configurations.
- Result publication.
- Individual report generation.
- Arm-level report generation.
- Whole-class report generation.
- Whole-school report generation.
- CBT practice isolation.
- Formal CBT integration.
- Dynamic permissions.
- Cross-jurisdiction restrictions.
- Dashboard and export reconciliation.

Do not merely test that pages return HTTP 200.

Verify actual business outcomes and expected data.

## 39. Visual and manual acceptance

I need to see and understand how the portal operates.

Generate actual review materials showing:

- Headquarters academic configuration.
- Central subject catalogue.
- Headquarters scheme of work management.
- School academic setup.
- Class and arm management.
- School subject selection.
- Teacher assignment.
- Bulk learner admission.
- Learner login.
- School class statistics.
- LGEA statistics.
- Headquarters statewide class statistics.
- Gender distributions.
- Age distributions.
- Learner progression.
- Result publication.
- Actual learner report cards.

Where secure browser automation remains unavailable, provide exact manual testing instructions.

Provide secure synthetic test accounts through an appropriate activation or recovery procedure.

Do not expose reusable administrator passwords in documentation.

Generate sample PDFs for two, three, four and eight CA configurations.

Provide a sample whole-class report containing learners from multiple arms.

Provide a sample whole-school report.

Clearly distinguish actual browser verification from automated HTTP testing.

## 40. Preserve all other contracted modules

This academic architecture correction must not remove or neglect:

- Official public website.
- Dynamic CMS.
- Staff management.
- Learner management.
- Digital identity cards.
- Secure QR verification.
- Attendance.
- Results.
- CBT.
- E-diary.
- Lesson notes.
- Schemes of work.
- E-library.
- E-learning.
- Store and inventory.
- School inspection.
- Educational intelligence.

Ensure these modules use the shared organisational, academic and registry structures.

Do not create disconnected duplicate records.

## 41. Execution priorities

Execute in the following order.

### Priority A

Inspect the original KEMIS application and existing NSUBEB implementation.

Identify the architectural and functional gaps.

### Priority B

Correct the headquarters-controlled education levels, class levels, subjects, curriculum and schemes of work.

### Priority C

Complete the school academic setup workflow, school class offerings, arms, subject selection and teacher assignment.

### Priority D

Complete learner admission, secure learner accounts, class placement and session-to-session progression.

### Priority E

Complete school, class, arm, LGEA and statewide educational statistics.

### Priority F

Integrate the corrected academic architecture with attendance, schemes, lesson notes, diary, assessment, results and CBT.

### Priority G

Improve administrative navigation and generate professional report samples.

### Priority H

Execute regression tests, statistical reconciliation, security verification and delivery preparation.

Do not stop after producing an implementation plan.

Execute the actual work.

Avoid unnecessary architectural expansion.

Prioritise the contracted requirements and the delivery deadline.

## 42. Documentation and continuity

Update:

- AGENTS.md.
- CLAUDE.md.
- HANDOVER_CURRENT.md.
- DELIVERY_CHECKPOINT.md.
- Requirements and Acceptance Matrix.
- Dynamic Configuration Standard.
- Configuration Register.
- KEMIS Code Reuse Register.
- Production Readiness Register.

Create a clear academic architecture document explaining:

- Headquarters responsibilities.
- LGEA responsibilities.
- School responsibilities.
- Statewide class levels.
- School class offerings.
- Class arms.
- Central subjects.
- School subject selection.
- Schemes of work.
- Teacher assignments.
- Learner placements.
- Historical progression.
- Statistical aggregation.

Include an entity relationship diagram.

Maintain a persistent implementation checkpoint so that Codex can resume development without repeating completed work.

## 43. Final implementation report

Provide an evidence-based report containing:

1. Original KEMIS functionality inspected.
2. Existing NSUBEB architectural gaps identified.
3. Academic architecture corrections completed.
4. Headquarters configuration capabilities.
5. School academic setup workflow.
6. Class and arm management.
7. Central subject catalogue.
8. School subject selection.
9. Headquarters scheme of work management.
10. Scheme, lesson note and diary integration.
11. Learner bulk admission and authentication.
12. Historical learner progression.
13. Class and arm statistical verification.
14. LGEA statistical verification.
15. Statewide statistical verification.
16. Age and gender distribution verification.
17. Repetition and dropout reporting.
18. Historical and periodic reporting.
19. Results and CBT integration.
20. Generated learner report samples.
21. Dynamic permission verification.
22. Automated test results.
23. Actual browser verification.
24. Outstanding manual verification.
25. Remaining functional gaps.
26. Remaining production readiness requirements.

Do not claim that unexecuted tests have passed.

Do not provide speculative completion percentages.

## Final authorisation

Proceed immediately with the inspection, correction and integration of the existing NSUBEB application.

The central academic architecture must follow this principle:

HEADQUARTERS DEFINES AND APPROVES.

LGEAs SUPERVISE AND MONITOR.

SCHOOLS SELECT, IMPLEMENT AND ADMINISTER.

TEACHERS DELIVER AND RECORD.

LEARNERS PARTICIPATE AND PROGRESS.

THE EMIS COLLECTS, PRESERVES, AGGREGATES AND ANALYSES THE RESULTING EDUCATIONAL DATA.

This is the system I want.

It must not merely be a result management application with additional disconnected modules.

It must be a comprehensive, professional, dynamic and historically accurate statewide Education Management Information System.

Everything that can reasonably be dynamic must be dynamic.

Preserve all existing working functionality.

Do not import real institutional records or publicly deploy without my explicit approval.

## 44. Addendum (17 Dec 2026): impersonation, interface and reporting

### Impersonation
- Headquarters may impersonate any LGEA office, school, staff member or learner.
- An LGEA may impersonate only schools within its jurisdiction, and their staff and learners.
- School staff and learners may not impersonate anyone.
- Impersonation is a dynamic permission scoped through the unit tree, never a role-name check.
- A user may impersonate a target only if every unit the target can act on lies inside
  the impersonator's own scope for the impersonate permission.
- Every impersonation is started by POST with a reason, regenerates the session,
  expires after a configurable time, shows a persistent banner, and is fully audited.
- Every action taken records both the real user and the impersonated user.
- While impersonating, these are always blocked: password and credential changes,
  role or permission changes, starting another impersonation, and any approval,
  publication or release step that depends on separation of duties.

### Interface
- The administrative portal adopts the KEMIS backend look: sidebar layout, top bar,
  cards, tables and forms. KEMIS markup is adapted, never its insecure logic.
- The public website keeps its current design and is improved, not replaced.

### Reporting
- Every statistical table supports on-screen view, PDF export, Excel export and charts.
- All three are generated from the same query, so exports always match the screen.
- Reports carry state branding, filters applied, reporting date and generated-by.

## 45. Nasarawa sample data: seeded data for owner acceptance at every phase

**Revised in Phase 4A (18 December 2026), on the owner's instruction.** The synthetic "Demo State" (DEMO-* units,
Demo North and Demo South, Demonstration Primary School) is replaced by Nasarawa reference data with synthetic people.
The DEMO-* and DEV-* units and their users are retired (set inactive, never deleted). Expected counts live in
`docs/SAMPLE_DATA_EXPECTED.md` (formerly `DEMO_STATE_EXPECTED.md`). The superseded Demo State text is kept at the
end of this section for history.

### Rules
- Organisation names are real: the 13 Nasarawa LGEAs and a small set of real basic schools. Every school is marked
  "To be confirmed by NSUBEB", carries a source note and has a provisional code (`NS-<LGA>-<nnn>`).
- Every person is synthetic, with culturally appropriate synthetic Nigerian names that are generated, never taken
  from real people. Each is tagged `people.extra.sample = true`, shows a SAMPLE DATA badge, and the dashboard shows a
  notice while any exist. Sample logins end in `@demo.nsubeb.invalid`.
- No official logo or crest is downloaded or copied. Branding shows a text placeholder until NSUBEB supplies its logo.
- The seeder is idempotent and runs only when APP_ENV is local (nsubebdev) or testing (nsubebtest). It works through
  the portal's own services. Seeder: `php artisan nsubeb:demo-seed`; each phase extends it.
- `php artisan nsubeb:demo-passwords` sets fresh random passwords for the current sample accounts only and prints them
  once. Passwords are never written to any file.
- `php artisan nsubeb:sample-purge` (dev and test only) retires every sample-tagged person and their logins. It is a
  go-live step in PRODUCTION_READINESS_REGISTER.md.

### Organisation
- HQ: the existing HQ unit (code HQ), branded "Nasarawa State Universal Basic Education Board" (NSUBEB).
- LGEAs: one per LGA, code `LGEA-<LGA>`, name "<LGA> LGEA", linked to `lgas`, with the HQ town recorded:
  Akwanga (Akwanga), Awe (Awe), Doma (Doma), Karu (New Karu), Keana (Keana), Keffi (Keffi), Kokona (Garaku),
  Lafia (Lafia), Nasarawa (Nasarawa), Nasarawa Eggon (Eggon), Obi (Obi), Toto (Toto), Wamba (Wamba).
- Schools (13) in Akwanga, Keffi, Lafia, Karu, Doma and Nasarawa; the other LGEAs are empty on purpose. See
  SAMPLE_DATA_EXPECTED.md for the list, types and populations.

### Accounts
- HQ: hq.admin (SUBEB administrator), hq.emis (EMIS officer), hq.officer2 (academic standards officer, the second
  officer who publishes or drafts standards; cannot reopen a closed period).
- LGEA: lafia.admin, keffi.admin, karu.admin.
- Schools: a head teacher and one teacher at Central Pilot Primary School New Karu (cpk), Lafia East Pilot Primary
  School (lep), Kofar Hausa Primary School (khp) and GJSS Koroduma (gjk).
- Learners: cpk.learner1 to cpk.learner3 at Central Pilot, placed in Primary 4A 2026/2027.

### Academic data (Phase 4A)
- Sessions 2025/2026 (closed, all terms closed) and 2026/2027 (open; First Term current and open; Second and Third
  Term planned), with mid-term, vacation and resumption dates.
- HQ standards: education levels ECCDE, Primary and Junior Secondary; class levels ECCDE 1 to JSS 3 with progression;
  school types mapped to levels; the NERDC 2025 subject list, choice groups and class-subject matrix; NSUBEB Standard
  Grading and mid-term standing bands; four result formats (4, 2, 3 and 8 CAs plus exam); behaviour traits, rating key
  and comment bank.
- Later phases extend this: Phase 4B school setup (offerings, arms, subject selection), Phase 5 learner IDs and
  populations, Phase 7 schemes and lesson notes, Phase 8 scores and report cards on these formats.

### Superseded Demo State (before Phase 4A, kept for history)
> "Demo State" dataset is therefore maintained and extended phase by phase.
> 
> ### Rules
> - All demo data is synthetic. No real names of schools, staff or learners.
> - Every demo unit code starts with DEMO-. Every demo person and user is tagged as demo
>   (for example `people.extra.demo = true`; demo emails end in `@demo.nsubeb.invalid`).
> - The seeder is idempotent: running it twice creates no duplicates. It never deletes or
>   edits non-demo records. It runs only when APP_ENV is local and the database is nsubebdev
>   or nsubebtest.
> - Seeder: `php artisan nsubeb:demo-seed`. Each phase extends this one seeder; it does not
>   create a parallel one.
> - Passwords are never written to any file or document. `php artisan nsubeb:demo-passwords`
>   sets fresh random passwords for demo accounts only and prints them once in the terminal.
>   It refuses to run outside local or against any database other than nsubebdev.
> - Demo data must be visible through the normal portal screens. Do not build special demo pages.
> 
> ### Organisation
> - Demo State Headquarters (DEMO-HQ), with an EMIS department.
> - LGEA Demo North (DEMO-DN) and LGEA Demo South (DEMO-DS). Phase 6 adds LGEA Demo East
>   (DEMO-DE) and moves one school from Demo South to Demo East with an effective date,
>   to test historical jurisdiction.
> - Schools:
>   | Code | School | LGEA | Offers |
>   |---|---|---|---|
>   | DEMO-DPS | Demonstration Primary School | Demo North | Primary 1 to 6 |
>   | DEMO-NMP | North Model Primary School | Demo North | Primary 1 to 6 |
>   | DEMO-JSN | Junior Secondary School North | Demo North | JSS 1 to 3 |
>   | DEMO-SCP | South Community Primary School | Demo South | Primary 1 to 3 only |
>   | DEMO-SBS | South Basic School | Demo South | Primary 1 to 6 and JSS 1 to 3 (moves to Demo East in Phase 6) |
> 
> ### Accounts (one per line; all demo)
> - HQ: hq.admin (HQ administrator), hq.emis (EMIS officer, statistics and academic configuration).
> - LGEA: dn.admin, ds.admin (LGEA administrators); dn.officer (monitoring only).
> - Demonstration Primary School: dps.head (Head Teacher), dps.ict (ICT staff),
>   dps.exam (Examination officer), dps.teacher1 (class teacher of Primary 1A, teaches
>   Mathematics in Primary 1A, 1B, 1C), dps.teacher2 (class teacher of Primary 1B, teaches
>   English Language in Primary 1A and 1B).
> - Each other school: <code>.head and one <code>.teacher.
> - Learners: from Phase 5 onwards every demo learner has a learner ID login. Before that,
>   three demo learners at Demonstration Primary School have accounts.
> 
> ### Academic data (added from Phase 4)
> - Sessions 2025/2026 (historical) and 2026/2027 (current), each with three terms.
> - Demonstration Primary School, 2026/2027, Primary 1 with four arms:
>   1A 22 male + 18 female, 1B 19 + 21, 1C 24 + 16, 1D 20 + 20.
>   Expected: 4 arms, 85 male, 75 female, 160 total.
> - Every other school and class gets fixed, documented populations. The expected totals
>   per arm, class, school, LGEA and state are written in `docs/DEMO_STATE_EXPECTED.md`
>   and checked by an automated reconciliation test.
> - Scenarios included: an empty active arm, an archived arm, learners with no date of
>   birth, a learner who changed arm mid-session, repeaters, promoted learners,
>   a verified transfer, a confirmed dropout, a pending progression, and the historical
>   2025/2026 session with its own placements.
> - From Phase 7: one published scheme of work for Primary 1 Mathematics, First Term,
>   with lesson notes and diary entries by dps.teacher1.
> - From Phase 8: scores for Primary 1 at Demonstration Primary School under
>   2-CA, 3-CA, 4-CA and 8-CA assessment policies (one policy per demo school or class),
>   published results for Primary 1A, unpublished results for Primary 1B, one practice CBT
>   and one formal CBT.
