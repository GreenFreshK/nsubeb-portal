# Registry data dictionary

| Table | Meaning and keys | Protection |
|---|---|---|
| units, classifications, lgas | Existing organisation code, official name, parent, geographical LGA, classification and optional administrative subtype | Unique code, scoped tree |
| unit_history | Unit, name, parent, officer, effective timestamp, reason | Append-only via administration |
| catalog | Globally unique code, typed name, optional parent, position, active, eligible, duration days, calendar boundaries, field format and required flag, optional stage roles, required document, visibility, progression target and applicable register | Archive in place, form type locked, old and new values audited |
| school_profiles | Unit primary key, reference keys for ownership, operation, ward and community, address, contact, head, registration, year, latitude, longitude and extras | School edit |
| school_levels | School and education level | Unique pair |
| people | Kind, permanent identifier, optional unique official number and account, first, middle and family names, date of birth, gender, optional phone, email, address, origin, emergency information, previous school, extras and archive timestamp | Personal fields restricted in profiles. No required NIN, bank data, BVN or learner contact |
| appointments | Person, unit at appointment, group, category, designation, work classification, status, appointment type, appointment date, commencement, expiry, end, officer, reason and name snapshot | One current row, prior versions retained |
| postings | Person, unit, posting type, start, end, reason, officer | Primary only |
| secondary_postings | Person, target, posting type, officer, start, end and reason | Both units require staff.post. No automatic extra visibility |
| class_subjects | Class and subject | Unique pair. Offering can precede assignment |
| qualifications | Person, academic or professional award, institution, course, year, verification flag, verifier and time | Multiple rows |
| guardians, guardian_links | School, guardian name and phone, person, relationship and primary flag | One primary per learner. Matching name and phone within school. No login |
| class_groups | School, session, statewide level and local class name | Unique name per school and session |
| teaching | Person, school class, optional subject and unique slot | Blank subject denotes class teacher |
| enrolments | Person, school, admission number, status, start, end and optional closure date | Unique admission per school |
| placements | Person, enrolment, unit, class, start, end, progression policy, definition snapshot and reason | One current placement |
| movements | Person, source, destination, effective date, reason, requester, pending marker, stage and frozen policy | One pending per person |
| registry_changes | Person, unit, effective date, event, officer, reason and snapshot | Status and archive history |
| external_references | Person, configured educational issuer, reference | Unique per issuer and person, private profile access |
| registry_files | Random file key, person where applicable, unit, document reference, optional qualification, appointment or movement and timestamps | Private re-encoded JPEG |
| import_batches | Random key, owner, operation, encrypted rows and validation results, count and completion | Expires after one hour. Payload cleared on success or later preview cleanup |
| registry_views | Unit and module, title, widget ranks, columns, period and chart | Unique scope and module |

Dates use YYYY-MM-DD. Reference IDs are internal. Imports use stable codes except the local class key. Never use registry IDs as secrets.

## 5B extensions
Custom values can reference definition_versions via _versions. catalog.scope_id identifies the applicable subtree. scope_rules.amount is a bounded value or null for inheritance. print_versions.id identifies the definition behind issued_forms.version_id and inbox.version_id. import_batches.progress counts committed rows. See 27 for recovery semantics.

## Phase 5C
Appointment and posting intervals are start inclusive and end exclusive. A planned move changes the unit parent, leaving person identifiers and placement rows intact. school_changes stores the previous school values. print_versions.layout contains validated display fields and order. See 31 for ratio definitions.
