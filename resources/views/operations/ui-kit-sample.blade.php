<h3>Tokens</h3>
<div class="swatches">@foreach(['bg' => 'Background', 'surface' => 'Surface', 'surface3' => 'Surface 3', 'primary' => 'Primary', 'accent' => 'Accent', 'text' => 'Text', 'muted' => 'Muted text', 'danger' => 'Danger'] as $k => $l)<span class="swatch sw-{{ $k }}"><i></i>{{ $l }}</span>@endforeach</div>
<h3>Page header and breadcrumb</h3>
<x-page-header title="Learner registry" subtitle="Demonstration Primary School" :crumbs="['Schools' => '#', 'Learners' => null]"><x-button icon="plus" size="sm">Add learner</x-button></x-page-header>
<h3>Stat cards</h3>
<div class="stats"><x-stat label="Learners" :value="160" icon="graduation-cap" href="#" sub="With an open enrolment"/><x-stat label="Class arms" :value="null" icon="layers" sub="Available after academic setup"/></div>
<x-card title="Card with actions"><x-slot:actions><x-button variant="ghost" size="sm" icon="download">Export</x-button></x-slot:actions><p>Cards group related content. Text uses the body token and meets AA contrast in both themes.</p></x-card>
<h3>Stat cards with tinted icon (Phase 3B)</h3>
<div class="stats"><x-stat label="Total schools" :value="5" icon="school" color="blue"/><x-stat label="Active" :value="5" icon="circle-check" color="green"/><x-stat label="Inactive or closed" :value="0" icon="circle-x" color="red"/><x-stat label="Learners" :value="78" icon="graduation-cap" color="orange"/></div>
<h3>Gradient tiles</h3>
<div class="tiles"><x-tile label="Total" :value="24" color="purple"/><x-tile label="Active" :value="22" color="green"/><x-tile label="Inactive" :value="2" color="orange"/><x-tile label="Male" :value="12" color="blue"/><x-tile label="Female" :value="12" color="pink"/></div>
<h3>Hero banner</h3>
<x-hero title="Sample Primary School" subtitle="Sample Ward, Sample LGA" initials="SP" :chips="['Sample LGEA', 'Primary', 'Public school', 'Session not set']"/>
<h3>Filter card and split button</h3>
<x-card class="filter-card"><p class="filter-title"><x-icon name="funnel"/>Filter learners</p>
<div class="filter-row"><label>Status<select name="kit-status-{{ $pane }}"><option>All statuses</option></select></label><label>Search<span class="input-prefix"><span><x-icon name="search"/></span><input name="kit-q-{{ $pane }}" placeholder="Name or ID"></span></label></div>
<div class="filter-actions"><a class="btn btn-clear" href="#"><x-icon name="rotate-ccw"/>Clear</a><button type="button"><x-icon name="funnel"/>Apply filters</button></div></x-card>
<x-split-button label="Admit learner" icon="user-plus" href="#" :items="[['#', 'user-plus', 'Single admission', 'Register one learner'], ['#', 'users', 'Bulk admission', 'Register multiple at once from Excel']]"/>
<h3>Directory table</h3>
<div class="table-wrap plain"><table><thead><tr><th>#</th><th>School</th><th>Learners</th><th>Status</th><th>ID</th><th>Gender</th><th class="right">Actions</th></tr></thead><tbody>
<tr><td class="num">#01</td><td><div class="entity"><span class="entity-logo">SP</span><div><strong>Sample Primary School</strong><small><span><x-icon name="hash"/>SMP-001</span><span><x-icon name="map-pin"/>SAMPLE WARD</span></small></div></div></td><td><span class="count-pill"><x-icon name="users"/>24</span></td><td><x-status/></td><td><span class="id-chip">SMP-L01</span></td><td><span class="gender gender-female">Female</span></td>
<td><div class="actions"><button type="button" class="act act-blue" aria-label="Enter"><x-icon name="eye"/></button><a class="act act-lilac" href="#" aria-label="Profile"><x-icon name="info"/></a><a class="act act-purple" href="#" aria-label="More"><x-icon name="ellipsis-vertical"/></a></div></td></tr>
<tr><td class="num">#02</td><td><div class="entity"><span class="entity-logo">SB</span><div><strong>Sample Basic School</strong><small><span><x-icon name="hash"/>SMP-002</span></small></div></div></td><td><span class="count-pill"><x-icon name="users"/>12</span></td><td><x-status :active="false" label="Closed"/></td><td><span class="id-chip">SMP-L02</span></td><td><span class="gender gender-male">Male</span></td><td></td></tr>
</tbody></table></div>
<h3>Bulk entry grid (style only)</h3>
<div class="alert alert-info"><x-icon name="info"/><div>Use <kbd>Tab</kbd> to move between cells and <kbd>Enter</kbd> for the next row.</div></div>
<div class="toolbar-row"><div class="chips"><span class="count-chip filled">Filled: 1</span><span class="count-chip">Empty: 1</span><span class="count-chip total">Total: 2</span></div><div class="page-actions"><button type="button" class="btn btn-outline btn-sm"><x-icon name="plus"/>+10 rows</button><button type="button" class="btn btn-danger-outline btn-sm"><x-icon name="rotate-ccw"/>Reset all</button></div></div>
<div class="table-wrap plain"><table class="grid-entry"><thead><tr><th>#</th><th>Surname <span class="req">*</span></th><th>First name <span class="req">*</span></th><th>Gender <span class="req">*</span></th></tr></thead><tbody>
<tr><td>1</td><td><input name="kit-s1-{{ $pane }}" value="Sample" aria-label="Surname"></td><td><input name="kit-f1-{{ $pane }}" value="Alpha" aria-label="First name"></td><td><select name="kit-g1-{{ $pane }}" aria-label="Gender"><option>Female</option></select></td></tr>
<tr><td>2</td><td><input name="kit-s2-{{ $pane }}" aria-label="Surname"></td><td><input name="kit-f2-{{ $pane }}" aria-label="First name"></td><td><select name="kit-g2-{{ $pane }}" aria-label="Gender"><option>Select</option></select></td></tr>
</tbody></table></div>
<h3>Buttons</h3>
<p><x-button>Primary</x-button> <x-button variant="secondary">Secondary</x-button> <x-button variant="danger">Danger</x-button> <x-button variant="ghost">Ghost</x-button> <x-button aria-busy="true">Loading</x-button> <x-button disabled>Disabled</x-button></p>
<h3>Badges and avatar</h3>
<p><x-badge>Default</x-badge> <x-badge type="success">Published</x-badge> <x-badge type="warning">Draft</x-badge> <x-badge type="danger">Revoked</x-badge> <x-badge type="info">Pending</x-badge> <x-badge type="primary">Primary</x-badge> <x-avatar name="Ada Learner"/></p>
<h3>Alerts and toast</h3>
<x-alert type="info">Information message.</x-alert><x-alert type="success">Saved successfully.</x-alert><x-alert type="warning">Check the effective date.</x-alert><x-alert type="danger">The file type is not allowed.</x-alert>
<div class="toast" role="status"><x-icon name="circle-check"/><div>Toast notification</div></div>
<h3>Filter bar</h3>
<x-filter-bar><x-input name="q-{{ $pane }}" label="Search" placeholder="Name or ID"/><x-select name="state-{{ $pane }}" label="Status" :options="['' => 'All', 'active' => 'Active']"/></x-filter-bar>
<h3>Data table</h3>
<x-table :headers="['Learner', 'Class', 'Status']"><tr><td>Ada Learner One</td><td>Primary 1A</td><td><x-badge type="success">Enrolled</x-badge></td></tr><tr><td>Bala Learner Two</td><td>Primary 1B</td><td><x-badge type="warning">Pending</x-badge></td></tr><tr><td>Chika Learner Three</td><td>Primary 1C</td><td><x-badge type="info">Transfer</x-badge></td></tr></x-table>
<x-table :headers="['Learner', 'Class']" empty="No learners match the filters."/>
<h3>Tabs</h3>
<x-tabs :id="'kit-'.$pane" :tabs="['one' => 'Overview', 'two' => 'History']"><div role="tabpanel" id="kit-{{ $pane }}-one">First panel content.</div><div role="tabpanel" id="kit-{{ $pane }}-two" hidden>Second panel content.</div></x-tabs>
<h3>Form controls</h3>
<form>
<x-input name="name-{{ $pane }}" label="Text input" placeholder="Type here" help="Helper text explains the field."/>
<x-input name="date-{{ $pane }}" label="Date input" type="date"/>
<label>Invalid input<input aria-invalid="true" value="12.55"></label><span class="field-error">Scores take at most one decimal place.</span>
<x-select name="select-{{ $pane }}" label="Select" :options="['1' => 'Primary 1', '2' => 'Primary 2']"/>
<x-checkbox name="check-{{ $pane }}" label="Checkbox" :checked="true"/>
<x-radio name="radio-{{ $pane }}" label="Radio group" :options="['view' => 'View', 'act' => 'Act']" selected="view"/>
<x-file name="file-{{ $pane }}" label="File upload" help="PDF, PNG or JPEG."/>
<label>Textarea<textarea rows="2"></textarea></label>
</form>
<h3>Modal and confirm</h3>
<p><x-button type="button" variant="secondary" data-open="kit-modal-{{ $pane }}">Open modal</x-button> <x-button type="button" variant="danger" data-confirm="This is a sample confirmation.">Confirm action</x-button></p>
<x-modal :id="'kit-modal-'.$pane" title="Sample modal"><p>Modal body content.</p><x-slot:footer><x-button type="button" variant="secondary" data-close>Close</x-button></x-slot:footer></x-modal>
<h3>Pagination, skeleton, empty state</h3>
<nav class="pagination" aria-label="Sample pagination"><span class="disabled">Previous</span><span>Page 1</span><a href="#">Next</a></nav>
<x-skeleton :lines="2"/>
<x-empty icon="inbox" title="No records yet" action="Add the first record" href="#">Records appear here once they are added.</x-empty>
