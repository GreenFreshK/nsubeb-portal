<div class="tag">News and media</div><h2>Latest news</h2>
<div class="stories">
@foreach(['book'=>['Learning','Reading together in the classroom','Children reading an illustrated book','A sample feature about using picture books to invite children to describe what they see and predict what happens next.'],'staff'=>['Teaching','Sharing ideas for lesson planning','Teachers taking notes together','A development example of a teacher resource article covering lesson objectives, group activities and feedback.']] as $file=>[$category,$title,$desc,$copy])
<article><img loading="lazy" src="/review/{{ $file }}.webp" alt="{{ $desc }}"><div><small>{{ $category }} &middot; Sample &middot; Date pending</small><h3>{{ $title }}</h3>
<details><summary>Read sample article</summary><p>{{ $copy }}</p></details></div></article>
@endforeach</div>
<div id="gallery"><h3>Media gallery</h3><div class="photos">
@foreach(['campus'=>'School grounds','a-small'=>'Classroom portrait','lab'=>'Learning with technology','b-small'=>'Walking to school'] as $file=>$desc)
<img loading="lazy" src="/review/{{ $file }}.webp" alt="{{ $desc }}">
@endforeach</div><p class="note">AI-generated examples. Official photographs and videos pending.</p></div>