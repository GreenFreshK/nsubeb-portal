<?php

namespace App;

use App\Http\Sheets;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ImportQueue
{
    public function status(\Illuminate\Http\Request $r, string $id)
    {
        $b = DB::table('import_batches')->where('user_id', auth()->id())->find($id);
        abort_unless($b, 404);
        abort_unless(app(Education::class)->units('registry.import')->exists(), 403);
        if ($r->isMethod('get')) {
            return view('education.progress', compact('b'));
        }
        $retry = $r->input('action') === 'retry';
        if (! $retry) {
            abort_unless(Scope::resolve(Scope::home('registry.import'), 'import_cancel')->amount, 403);
        }
        DB::transaction(function () use ($id, $retry) {
            $b = DB::table('import_batches')->lockForUpdate()->find($id);
            abort_if($b->expires_at < now() || ! in_array($b->state, $retry ? ['failed', 'invalid'] : ['queued', 'failed', 'validating']), 409);
            DB::table('import_batches')->where('id', $id)->update(['state' => $retry ? ($b->state === 'invalid' ? 'validating' : 'queued') : 'cancelled', 'payload' => $retry ? $b->payload : '', 'failures' => 0, 'message' => null]);
            Registry::audit($retry ? 'batch.retry' : 'batch.cancel', ['batch' => $id, 'committed' => $b->progress]);
        });

        return redirect('/imports/'.$id);
    }

    public function step($id, $hook = null)
    {
        $previous = auth()->user();
        $start = null;
        try {
            return DB::transaction(function () use ($id, $hook, &$start) {
                $b = DB::table('import_batches')->lockForUpdate()->find($id);
                if (! $b || ! in_array($b->state, ['queued', 'validating'])) {
                    return false;
                }
                $start = $b->progress;
                $user = User::where('active', true)->findOrFail($b->user_id);
                auth()->setUser($user);
                abort_if($b->expires_at < now(), 409);
                [$columns,$rows,$errors,$versions] = decrypt($b->payload);
                $s = new Sheets(app(Education::class));
                $e = app(Education::class);
                $scope = Scope::home('registry.import');
                abort_unless($scope, 403);
                $e->check(count($rows) <= Scope::resolve($scope, 'import_rows')->amount, 'Row limit changed.');
                $e->check($columns === $s->columns($b->kind), 'Template changed. Submit a new workbook.');
                if ($b->state === 'validating') {
                    [$errors,$versions] = $s->previewRows($rows, $columns, $b->kind, $hook);
                    DB::table('import_batches')->where('id', $id)->update(['state' => 'preview', 'message' => null, 'payload' => encrypt([$columns, $rows, $errors, $versions]), 'failures' => count($errors)]);
                    Registry::audit('batch.validated', ['batch' => $id, 'errors' => count($errors)]);

                    return true;
                }
                $hook && $hook('start');
                $s->executeRows($columns, array_slice($rows, $start, 100), $b->kind, $versions, $hook);
                $n = min($b->count, $start + 100);
                $done = $n === $b->count;
                $hook && $hook('transaction');
                DB::table('import_batches')->where('id', $id)->update(['progress' => $n, 'state' => $done ? 'completed' : 'queued', 'completed' => $done ? now() : null, 'payload' => $done ? '' : $b->payload, 'updated_at' => now(), 'attempts' => $b->attempts + 1]);
                Registry::audit($done ? 'registry.imported' : 'batch.chunk', ['batch' => $id, 'from' => $start, 'through' => $n]);
                if ($done) {
                    Library::send('import.complete', $scope, $id);
                }
                $hook && $hook('status');

                return true;
            }, 3);
        } catch (\Throwable $x) {
            DB::transaction(function () use ($id, $start, $x) {
                $b = DB::table('import_batches')->lockForUpdate()->find($id);
                if (! $b || $b->progress !== $start || ! in_array($b->state, ['queued', 'validating'])) {
                    return;
                }
                $state = $b->state === 'validating' ? ($b->attempts >= 2 ? 'invalid' : 'validating') : 'failed';
                $msg = $x instanceof \Illuminate\Validation\ValidationException ? collect($x->errors())->flatten()->first() : 'Processing stopped. Check access and references before retry.';
                DB::table('import_batches')->where('id', $id)->update(['state' => $state, 'failures' => 1, 'message' => substr($msg, 0, 230), 'attempts' => $b->attempts + 1]);
                Registry::audit('batch.failed', ['batch' => $id, 'position' => $start, 'exception' => get_class($x)]);
                if (auth()->id() === $b->user_id && auth()->user()->active && ($scope = Scope::home('registry.import'))) {
                    Library::send('import.failed', $scope, $id);
                }
            });

            return false;
        } finally {
            auth()->forgetUser();
            if ($previous) {
                auth()->setUser($previous);
            }
        }
    }
}
