<?php
// Studio › Chat questions: what buyers asked that the chat couldn't answer (and who asked for a
// person), most asked first. Each one can teach the chat in place: its words go into an answer, or
// a new answer is written, and pages that were live with no other changes go live with it.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Chat;
use Venturi\Db;
use Venturi\Publisher;

final class ChatQuestions
{
    public function index(): void
    {
        $store = current_store();
        $open = Chat::open((int) $store['id']);
        $answers = [];
        foreach (array_unique(array_map(fn($q) => (int) $q['step_id'], $open)) as $sid) {
            $a = Chat::answers($sid);
            // An answer with a [part to fill in] isn't on the live page yet: the list says so.
            $answers[$sid] = $a ? array_map(fn($r) => (trim((string) ($r['title'] ?? '')) ?: mb_strimwidth(trim(strip_tags((string) ($r['answer'] ?? ''))), 0, 48, '…'))
                . (Chat::unfinished((string) ($r['answer'] ?? '')) ? ' (not finished)' : ''), $a[2]) : [];
        }
        $done = (int) Db::value("SELECT COUNT(*) FROM chat_questions WHERE store_id = ? AND status = 'done'", [$store['id']]);
        // What the AI answered is listed apart: to check, and to keep as a fixed answer (instant and free next time).
        $ai = array_values(array_filter($open, fn($q) => $q['kind'] === 'ai'));
        $open = array_values(array_filter($open, fn($q) => $q['kind'] !== 'ai'));
        studio_page('studio/chat/index', ['title' => 'Chat questions', 'nav' => 'chat', 'store' => $store, 'open' => $open, 'ai' => $ai, 'answers' => $answers, 'done' => $done]);
    }

    /** teach (add words to an answer, or a new answer), done, or delete. */
    public function act(string $id): void
    {
        $store = current_store();
        if ($id === 'clear') {
            Db::run("DELETE FROM chat_questions WHERE store_id = ? AND status = 'done'", [$store['id']]);
            flash('success', 'Answered questions cleared.');
            redirect(studio_url('chat'));
        }
        $q = Db::one('SELECT * FROM chat_questions WHERE id = ? AND store_id = ?', [(int) $id, $store['id']]);
        if (!$q) {
            abort(404);
        }
        $do = (string) input('do');
        if ($do === 'delete') {
            Db::run('DELETE FROM chat_questions WHERE id = ?', [$q['id']]);
            flash('success', 'Question removed.');
            redirect(studio_url('chat'));
        }
        if ($do === 'teach') {
            $words = implode(', ', Chat::words((string) input('words')));
            $to = (string) input('rule');
            $answer = mb_substr(trim((string) input('answer')), 0, 8000);
            if ($words === '') {
                flash('error', 'Type the words that should find the answer.');
                redirect(studio_url('chat'));
            }
            if ($to === 'new' && $answer === '') {
                flash('error', 'Write the new answer.');
                redirect(studio_url('chat'));
            }
            $rule = $to === 'new' ? null : max(0, (int) $to);
            $live = Chat::teach((int) $q['step_id'], $rule, $words, $answer, mb_substr(trim((string) input('title')), 0, 40));
            if ($live > 0) {
                Publisher::store((int) $store['id']);
            }
            $target = $rule !== null ? (Chat::answers((int) $q['step_id'])[2][$rule] ?? null) : null;
            flash('success', match (true) {
                $target !== null && Chat::unfinished((string) ($target['answer'] ?? '')) => 'Learned. That answer still has a [part to fill in]: finish it in the editor and the page answers with it.',
                $live > 0 => 'Learned. The live page answers it now.',
                default => 'Learned. Publish the page to put it live.',
            });
        } else {
            flash('success', $q['kind'] === 'ai' ? 'Checked.' : 'Marked as answered.');
        }
        Db::update('chat_questions', ['status' => 'done'], 'id = ?', [$q['id']]);
        redirect(studio_url('chat'));
    }
}
