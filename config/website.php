<?php

return [
    // Parts of the home page, in their first order. The order and what is shown are set under Website, name and logo.
    'blocks' => ['hero' => 'Banner', 'statistics' => 'Figures', 'chairman' => 'Welcome message of the Executive Chairman', 'links' => 'Quick links', 'stories' => 'Stories with pictures', 'about' => 'About the Board', 'board' => 'Members of the Board', 'management' => 'Management team', 'departments' => 'Departments',
        'news' => 'Latest news', 'programmes' => 'Programmes and projects', 'services' => 'Digital services', 'documents' => 'Notices and publications', 'gallery' => 'Photo gallery'],
    'types' => ['service' => 'Digital service', 'news' => 'News', 'announcement' => 'Announcement', 'notice' => 'Public notice', 'project' => 'Project', 'programme' => 'Programme', 'publication' => 'Publication', 'album' => 'Photo album', 'video' => 'Video', 'leader' => 'Board member or director', 'chairman' => 'Executive Chairman', 'department' => 'Department', 'about' => 'About the Board', 'mandate' => 'Mandate', 'contact' => 'Contact', 'privacy' => 'Privacy', 'accessibility' => 'Accessibility', 'page' => 'Static page', 'hero' => 'Homepage banner', 'statistic' => 'Public statistic', 'navigation' => 'Navigation link', 'social' => 'Social media', 'branding' => 'Website name and logo', 'picture' => 'Website picture'],
    'pages' => ['about' => 'About the Board', 'mandate' => 'Vision, mission and mandate', 'leadership' => 'Board and management', 'chairman' => 'Executive Chairman', 'departments' => 'Departments and units', 'programmes' => 'Programmes and projects', 'news' => 'News and announcements', 'notices' => 'Public notices', 'publications' => 'Publications and downloads', 'photos' => 'Photo gallery', 'videos' => 'Video gallery', 'services' => 'Digital services', 'contact' => 'Contact', 'search' => 'Search', 'privacy' => 'Privacy notice', 'accessibility' => 'Accessibility'],
    'groups' => ['leadership' => ['leader', 'chairman'], 'departments' => ['department'], 'programmes' => ['programme', 'project'], 'news' => ['news', 'announcement'], 'notices' => ['notice'], 'publications' => ['publication'], 'photos' => ['album'], 'videos' => ['video']],
    // The editing page, /admin/website: part => [what it is, explanation, icon, types, only this group of leaders].
    'sections' => [
        'chairman' => ['Executive Chairman', 'Portrait and welcome message', 'circle-user', ['chairman'], null],
        'board' => ['Members of the Board', 'Pictures, names and positions', 'users-round', ['leader'], 'board'],
        'management' => ['Management team', 'Directors and other heads', 'briefcase', ['leader'], 'management'],
        'departments' => ['Departments', 'What each one does', 'building-2', ['department'], null],
        'home' => ['Banner and its text', 'Top of the home page, and figures', 'chart-column', ['hero', 'statistic'], null],
        'pictures' => ['Pictures of the website', 'Banner slides, stories and page headers', 'image', ['picture'], null],
        'about' => ['About the Board', 'History and mandate', 'info', ['about', 'mandate'], null],
        'news' => ['News and notices', 'News, announcements and public notices', 'bell', ['news', 'announcement', 'notice'], null],
        'work' => ['Programmes and projects', 'What the Board is doing', 'target', ['programme', 'project'], null],
        'media' => ['Photos, videos and publications', 'Albums, films and documents', 'video', ['album', 'video', 'publication'], null],
        'contact' => ['Contact and social media', 'Address, phone and accounts', 'map-pin', ['contact', 'social'], null],
        'site' => ['Name, logo and menu', 'Colours, order of the home page, links', 'palette', ['branding', 'navigation', 'service', 'page', 'privacy', 'accessibility'], null],
    ],
    // Shown in an order the editor sets with arrows. Everything else is shown newest first.
    // Where a picture is shown. A banner or a story can have several, in the order of the editor.
    'places' => ['banner' => 'Slides at the top of the home page', 'story' => 'Story on the home page: picture with text', 'about' => 'Behind the history of the Board', 'welcome' => 'Behind the Executive Chairman on the message page', 'page' => 'Behind the title of the other pages'],
    'ordered' => ['picture', 'leader', 'department', 'statistic', 'social', 'navigation', 'service'],
    // One of each is enough. The editing page then offers no second one.
    'single' => ['chairman', 'hero', 'contact', 'branding', 'privacy', 'accessibility', 'about', 'mandate'],
    'leaders' => ['board' => 'Members of the Board', 'management' => 'Management team'],
    'icons' => ['building-2', 'briefcase', 'chart-column', 'users-round', 'trending-up', 'graduation-cap', 'package', 'clipboard-check', 'list-checks', 'presentation', 'globe', 'school', 'users', 'book-open', 'library', 'shield', 'map-pin', 'target', 'lightbulb', 'calendar'],
    'networks' => ['x' => 'X (Twitter)', 'facebook' => 'Facebook', 'whatsapp' => 'WhatsApp', 'tiktok' => 'TikTok', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'other' => 'Other'],
    'rights' => ['view', 'create', 'edit', 'upload', 'submit', 'approve', 'publish', 'unpublish', 'archive', 'settings', 'navigation', 'statistics'],
    'privileged' => ['service' => 'settings', 'navigation' => 'navigation', 'statistic' => 'statistics', 'social' => 'settings', 'branding' => 'settings', 'contact' => 'settings', 'hero' => 'settings', 'picture' => 'settings'],
    // Details of an entry, beside its title, summary and text.
    'options' => ['forest', 'gold', 'footer', 'blocks', 'position', 'location', 'progress', 'start', 'finish', 'byline', 'seo_title', 'description', 'url', 'provider', 'video_id', 'value', 'source', 'as_of', 'role', 'group', 'department', 'icon', 'network', 'address', 'phone', 'email', 'place', 'page'],
    'video_hosts' => ['youtube' => 'https://www.youtube-nocookie.com/embed/', 'vimeo' => 'https://player.vimeo.com/video/'],
];
