<div class="assign-row bh-row bh-row-rating" data-row><span class="row-number" data-row-number></span>
<label>Value<input type="number" name="value[]" min="1" max="{{ App\Behaviour::MAX_RATING }}" step="1" inputmode="numeric" value="{{ $value }}" placeholder="5"></label>
<label>What it means<input name="label[]" maxlength="40" value="{{ $name }}" placeholder="e.g. Excellent"></label>
<div class="row-buttons"><button type="button" class="btn btn-danger-outline btn-sm" data-row-remove aria-label="Remove this rating" title="Remove"><x-icon name="x"/></button></div></div>
