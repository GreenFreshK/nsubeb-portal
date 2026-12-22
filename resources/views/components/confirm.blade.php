{{-- One shared confirm dialog. Any form button with data-confirm="question" opens it; without JavaScript the form submits normally. --}}
<dialog id="confirm-dialog" aria-labelledby="confirm-title">
<div class="modal-head"><h2 id="confirm-title">Please confirm</h2></div>
<div class="modal-body"><p data-confirm-text></p></div>
<div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Cancel</button><button type="button" class="btn btn-danger" data-confirm-yes>Confirm</button></div>
</dialog>
