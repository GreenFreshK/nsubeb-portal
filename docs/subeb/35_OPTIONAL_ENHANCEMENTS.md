# Deferred and optional enhancements

These items were not completed before delivery. They are recorded here so that nothing is silently omitted. Items marked "decision" need a stakeholder or owner decision first.

| Area | Item | Why it is deferred |
|---|---|---|
| All modules | Manual browser and mobile acceptance with screenshots | The browser sandbox failed in Phase 5C. A person needs to review the pages in a working browser |
| Cards | Phone-camera QR scan test | No camera or decoder is available in the build environment. The encoder is verified against reference values only |
| Cards | Batch printing on A4 sheets of several cards, and photo cropping | CR80 single-card pages are delivered. Sheet layouts depend on the printer and card stock (decision) |
| Attendance | Period-by-period learner attendance | Daily registers are delivered. Per-period registers need the timetable definition (decision) |
| Attendance | Register completeness for areas over 200 schools | It is computed per school. A summary table or queued job is needed at statewide scale |
| Results | Guardian access to results | The guardian portal is intentionally disabled under the Phase 5 decision (decision) |
| Results | CBT question types beyond single-answer multiple choice | Only single-answer multiple choice is delivered |
| Results | Cumulative promotion rules derived from results | Promotion stays a manual placement decision under the existing progression rules (decision) |
| Curriculum | Full-text editor and printable lesson-note template | Lesson notes are plain text. A printable layout can reuse the templates and notices module |
| E-library | Offline downloads for low-connectivity devices and video transcoding | These need hosting and licence decisions (decision) |
| E-learning | Discussion forums and live classes | Not in R08. External services would be needed (decision) |
| Store | Expiry dates and batch numbers for consumables | Not required by R05 at item level |
| Inspection | Offline capture on mobile with later sync | Pages work on mobile browsers online only |
| Intelligence | Pre-computed statewide summary tables and charts beyond meter bars | Live queries were delivered. Large-scale performance needs a load test first |
| Notifications | SMS and email delivery | External channels are disabled by design. They need an approved processor (decision) |
| Integration | Public API for other government systems | Not requested. It would need an authentication and data-sharing agreement (decision) |
