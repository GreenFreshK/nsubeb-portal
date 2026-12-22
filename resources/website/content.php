<?php

/*
 | The first official content of the public website, as NSUBEB supplied it on 20 December 2026: "Images of Directors",
 | "Request for E-Learning and Digital Library Platform", the logo and the portrait of the Executive Chairman.
 | Loaded once by php artisan nsubeb:website-content. After that it is edited on screen, under Public website; an entry
 | that exists is never changed by the command. "image" is a file in this folder.
 */

$leader = fn (string $name, string $role, string $image, string $group = 'management', ?string $department = null) => ['type' => 'leader', 'title' => $name, 'role' => $role, 'group' => $group, 'department' => $department, 'image' => $image];
$department = fn (string $name, string $icon, string $does) => ['type' => 'department', 'title' => $name, 'icon' => $icon, 'summary' => $does];
$picture = fn (string $place, string $title, string $image, string $alt, array $more = []) => ['type' => 'picture', 'place' => $place, 'title' => $title, 'image' => $image, 'alt' => $alt] + $more;

return [
    ['type' => 'branding', 'title' => 'Nasarawa State', 'summary' => 'Universal Basic Education Board', 'footer' => 'Free, compulsory and qualitative basic education for every child in Nasarawa State.', 'image' => 'logo'],

    ['type' => 'hero', 'title' => 'Quality basic education for every child', 'summary' => 'Enrol your child for UBE. Better teaching and stronger schools in every community.',
        'body' => "## A good school within reach of every child

Basic education in Nasarawa State is free and compulsory. See how the Board makes it work."],

    ['type' => 'chairman', 'title' => 'Dr. Kassim Muhammad Kassim', 'role' => 'Executive Chairman, NSUBEB', 'image' => 'chairman',
        'summary' => 'We are using technology to ensure that no child is left behind, and no good teacher is left unheard.',
        'body' => <<<'TEXT'
Dear Pupils, Teachers, Parents and Stakeholders,

It is with great joy that I welcome you to the NSUBEB E-Learning and Digital Library — a platform built for both our learners and teachers.

For our pupils, it provides access to approved textbooks, lesson notes, videos, and revision materials, aligned with the national curriculum, anytime and anywhere while for our teachers, it provides a dedicated section to upload lessons taught, share lesson notes, and showcase best practices — so that a good lesson taught in Akwanga can benefit a child in Lafia, Karu, Wamba, Awe, Keffi, or any community in Nasarawa State.

You are welcome to the one-stop learning platform where real teaching and learning takes place.

This is in line with the vision of His Excellency, Engr. Abdullahi A. Sule, to provide free, qualitative and compulsory basic education. We are using technology to ensure that no child is left behind, and no good teacher is left unheard. I therefore, urge our teachers to upload regularly and our pupils to learn daily.

Welcome on board. Thank you and God bless.
TEXT],

    ['type' => 'about', 'title' => 'Brief history of the Board', 'summary' => 'Nasarawa State’s board, commonly called NSUBEB, serves as the state-level body responsible for basic education delivery, working with the federal UBE Commission and Local Government Education Authorities.',
        'body' => <<<'TEXT'
The Universal Basic Education (UBE) programme was launched nationally in 1999. The Compulsory, Free Universal Basic Education Act of 2004 required each State to establish a State Universal Basic Education Board to implement the programme.

Nasarawa State’s board—commonly called NSUBEB—serves as the state-level body responsible for basic education delivery, working with the federal UBE Commission and Local Government Education Authorities. The programme covers primary and junior secondary education.
TEXT],

    ['type' => 'mandate', 'title' => 'What NSUBEB does', 'summary' => 'These functions reflect the federal UBE framework and the Board’s stated responsibilities.',
        'body' => <<<'TEXT'
- Implementing UBE policies and programmes in the state.
- Supporting access to quality basic education in public schools.
- Supervising and coordinating Local Government Education Authorities.
- Managing and supporting teachers, including training and professional development.
- Providing and maintaining school facilities and learning resources.
- Monitoring school performance and the use of education funds.
TEXT],

    $department('Administration and Supplies', 'briefcase', 'Supports staff administration and the provision of office and operational supplies.'),
    $department('Finance and Accounts', 'chart-column', 'Manages budgets, accounts and education funds and income and expenditure records.'),
    $department('Physical Planning', 'building-2', 'Handles school construction, renovation and maintenance.'),
    $department('Social Mobilization', 'users-round', 'Ensures the functionality of SBMCs, conducts advocacy and sensitization to ensure enrollment, retention and completion of basic education for all school age population.'),
    $department('Planning, Research and Statistics', 'trending-up', 'Collects and analyses education data, supports planning, and tracks programme results.'),
    $department('Academic Services', 'graduation-cap', 'Supports school administration, pupil welfare and curriculum delivery and supports effective teaching and learning.'),
    $department('Procurement', 'package', 'Coordinates all procurement entities, ensures due diligence and maintains records of all contract awards.'),
    $department('Internal Audit', 'clipboard-check', 'Maintains and ensures proper records keeping and that financial standards are adhered to.'),
    $department('Monitoring and Evaluation', 'list-checks', 'Organises assessments and examinations, maintains promotion standards, monitors schools and checks that education standards are being met.'),
    $department('Teacher Professional Development', 'presentation', 'Coordinates teacher training and professional development.'),
    $department('Information and Protocol Unit', 'globe', 'Reports the activities of the Board to the outside world.'),

    $leader('Hon. Attah J. Allahnana', 'Permanent Member I', 'allahnana', 'board'),
    $leader('Haj. Fatima Ahmed', 'Permanent Member II', 'fatima-ahmed', 'board'),
    $leader('Hon. Jibrin Egwa Ogaji (Na-Gambo)', 'Permanent Member III', 'ogaji', 'board'),
    $leader('Haj. Hashiya Ahmed', 'Board Secretary', 'hashiya-ahmed', 'board'),

    $leader('Mr. David Zaki Makama (JP)', 'Director, Human Resources', 'makama', 'management', 'administration-and-supplies'),
    $leader('Engr. Mohammed Shuaibu Lakpa', 'Director, Physical Planning', 'lakpa', 'management', 'physical-planning'),
    $leader('Alh. Yusuf A. Yusuf', 'Director, Social Mobilization', 'yusuf', 'management', 'social-mobilization'),
    $leader('Dr. James Towo Aguma', 'Director, Academic Services', 'aguma', 'management', 'academic-services'),
    $leader('Mr. Joseph B. Ochekpo (JP)', 'Director, Internal Audit', 'ochekpo', 'management', 'internal-audit'),
    $leader('Mr. Yakubu Addra', 'Director, Monitoring and Evaluation', 'addra', 'management', 'monitoring-and-evaluation'),
    $leader('Alh. Musa Tanko Muhammad', 'Director, Procurement', 'tanko', 'management', 'procurement'),
    $leader('Mr. Christopher Ihuman', 'Director, Finance and Accounts', 'ihuman', 'management', 'finance-and-accounts'),
    $leader('Mrs. Laraba D. Ejim', 'Director, Teacher Professional Development', 'ejim', 'management', 'teacher-professional-development'),
    $leader('Muhammed Yusuf Ozegya', 'Acting Director, Planning, Research and Statistics', 'ozegya', 'management', 'planning-research-and-statistics'),

    ['type' => 'statistic', 'title' => 'Public schools', 'value' => 1473, 'summary' => 'Nursery and primary', 'icon' => 'school', 'source' => 'NSUBEB, approved for public use', 'as_of' => '2026-12-20'],
    ['type' => 'statistic', 'title' => 'Teachers', 'value' => 8939, 'summary' => '4,659 male and 4,280 female', 'icon' => 'presentation', 'source' => 'NSUBEB, approved for public use', 'as_of' => '2026-12-20'],
    ['type' => 'statistic', 'title' => 'Learners', 'value' => 316690, 'summary' => '167,964 boys and 148,726 girls', 'icon' => 'graduation-cap', 'source' => 'NSUBEB, approved for public use', 'as_of' => '2026-12-20'],

    // Illustrations made with AI for this website. Replace them with real pictures of schools on screen, part "Pictures of the website".
    $picture('banner', 'Pupils outside their school', 'b', 'Three laughing pupils in yellow and green uniforms outside their school'),
    $picture('banner', 'Writing in class', 'a', 'A smiling girl writing in her exercise book in a classroom'),
    $picture('banner', 'Reading with the teacher', 'c', 'A teacher reading a book with two pupils'),
    $picture('story', 'Learn anytime and anywhere', 'lab', 'A boy working at a computer beside his classmates', ['summary' => 'The NSUBEB E-Learning and Digital Library opens the classroom to every pupil in the State.', 'body' => "- Approved textbooks and lesson notes\n- Videos and revision materials\n- Aligned with the national curriculum"]),
    $picture('story', 'A good lesson reaches every community', 'staff', 'Teachers writing notes at a training', ['summary' => 'Teachers have a dedicated section of their own, so that a good lesson taught in Akwanga can benefit a child in Lafia, Karu, Wamba, Awe or Keffi.', 'body' => "- Upload lessons taught\n- Share lesson notes\n- Showcase best practices"]),
    $picture('about', 'A public school', 'campus', 'A school building with a green roof beside a large tree'),
    $picture('welcome', 'Teacher and pupils', 'c', 'A teacher reading a book with two pupils'),
    $picture('page', 'School building', 'campus', 'A school building with a green roof beside a large tree'),
    $picture('page', 'Teachers at a training', 'staff', 'Teachers writing notes at a training', ['page' => 'departments']),
    $picture('page', 'A picture book', 'book', 'Children turning the pages of a picture book', ['page' => 'publications']),
    $picture('page', 'In class', 'a', 'A smiling girl writing in her exercise book', ['page' => 'programmes']),
    $picture('page', 'At the computer', 'lab', 'A boy working at a computer beside his classmates', ['page' => 'services']),

    ['type' => 'contact', 'title' => 'Nasarawa State Universal Basic Education Board', 'phone' => '08035194352',
        'address' => "Old State Secretariat, Former Deputy Governor’s Office,\nBeside North Central Development Commission Office,\nMuhammadu Buhari Way (Shendam Road), Lafia"],

    ['type' => 'social', 'title' => '@NasarawaSUBEB', 'network' => 'x', 'url' => 'https://x.com/NasarawaSUBEB'],
    ['type' => 'social', 'title' => 'Nasarawa SUBEB channel', 'network' => 'whatsapp'],
    ['type' => 'social', 'title' => '@nasarawasubeb', 'network' => 'tiktok', 'url' => 'https://www.tiktok.com/@nasarawasubeb'],
];
