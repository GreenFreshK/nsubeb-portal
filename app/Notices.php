<?php

namespace App;

/**
 * What the bell at the top of every page shows: all that asks the signed-in person for attention, in one place,
 * instead of boxes on the dashboard (owner request, 21 December 2026).
 */
class Notices
{
    /** @return list<array{icon: string, title: string, text: string, url: ?string, count: int}> */
    public static function for(?int $context): array
    {
        $list = [];
        if ($n = StaffMail::unread()) {
            $list[] = ['icon' => 'inbox', 'title' => $n === 1 ? '1 new message' : "$n new messages", 'text' => 'Messages from the Board.', 'url' => '/messages', 'count' => $n];
        }
        if ($n = Ui::notices($context)) {
            $list[] = ['icon' => 'file-text', 'title' => $n === 1 ? '1 new document' : "$n new documents", 'text' => 'Published for your office or school in the last 30 days.', 'url' => "/library?unit=$context", 'count' => $n];
        }
        $me = Ops::me();
        $mine = $me?->kind === 'staff' ? StaffRecord::load((int) $me->id) : null;
        if ($mine && ! $mine->email) {
            $list[] = ['icon' => 'key-round', 'title' => 'Add your own email', 'text' => 'With a Gmail, Yahoo or other address you can recover a forgotten password yourself.', 'url' => '/my-profile#personal', 'count' => 1];
        }
        $todo = $mine ? array_filter(array_merge(...array_values(StaffRecord::asked($mine))), fn ($v) => ! $v) : [];
        if ($todo) {
            $list[] = ['icon' => 'circle-user', 'title' => 'Finish your staff record', 'text' => 'Still missing: '.implode(', ', array_slice(array_keys($todo), 0, 4)).(count($todo) > 4 ? ' and '.(count($todo) - 4).' more' : '').'.', 'url' => '/my-profile', 'count' => 1];
        }
        if (Dashboard::hasSample()) {
            $list[] = ['icon' => 'info', 'title' => 'Sample records', 'text' => 'Learners and staff marked as sample are made up. They are retired with nsubeb:sample-purge before go-live.', 'url' => null, 'count' => 0];
        }

        return $list;
    }
}
