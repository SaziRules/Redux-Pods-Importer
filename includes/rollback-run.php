<?php
if (!defined('ABSPATH')) exit;

/** Bind a sparse rollback selection to the owner's original receipts and process it in reverse order. */
final class RPI_Rollback_Run {
    private const PAGE = 25;

    public static function active(array $job): bool {
        return ($job['rollback_run']['state'] ?? '') === 'queued';
    }

    public static function redact(array &$job): void {
        unset($job['rollback_hashes'], $job['rollback_run']['key']);
    }

    private static function ready(array $job): void {
        if (self::active($job) || !in_array($job['status'], ['completed','stopped'], true) || !empty($job['pending']) || !$job['cursor']) {
            throw new RuntimeException('Complete or resolve the current operation before reviewing the import.', 409);
        }
    }

    private static function seal(array $job, array $page): string {
        return hash_hmac('sha256', serialize(['rollback-run-v1', get_current_blog_id(), get_current_user_id(),
            $job['token'], $job['cursor'], $job['receipt_revision'] ?? 0, $job['rollback_run']['id'] ?? '',
            $page['offset'], $page['kinds'], $page['digest'], $page['expires']]), wp_salt('nonce'));
    }

    private static function review(array $job, int $offset): array {
        self::ready($job);
        if ($offset < 0 || $offset % self::PAGE || $offset >= $job['cursor']) throw new RuntimeException('Invalid review page.');
        $schema = null;
        $hashes = [];
        $kinds = '';
        $results = RPI_Journal::results($job,$offset,self::PAGE);
        foreach ($results as $index => $receipt) {
            if ($receipt['row'] !== $offset+$index+2) throw new RuntimeException('A committed receipt is missing or out of order.', 409);
            $row = RPI_REST::inspect_rollback($job, $receipt, $schema, $snapshot);
            if (empty($row['eligible'])) {
                $kinds .= !empty($receipt['rolled_back']) || $receipt['status'] === 'skipped' ? 'S' : 'I';
            } else {
                $kinds .= $row['status'] === 'created' ? 'D' : ($row['live'] ? 'L' : 'U');
                $hashes[$row['row']] = hash('sha256',serialize($snapshot));
            }
        }
        if (count($results) !== min(self::PAGE,$job['cursor']-$offset)) throw new RuntimeException('Incomplete receipt window.',409);
        $page = ['offset'=>$offset, 'kinds'=>$kinds, 'digest'=>hash('sha256',serialize($hashes)), 'expires'=>time()+HOUR_IN_SECONDS];
        $page['seal'] = self::seal($job,$page);
        return ['page'=>$page,'next'=>$offset+count($results),'total'=>$job['cursor']];
    }

    public static function request(array $data): array {
        $action = $data['action'] ?? '';
        if ($action === 'review') {
            $offset = $data['offset'] ?? 0;
            if (!is_int($offset)) throw new RuntimeException('Invalid review offset.');
            return RPI_Schema::read_only(static fn() => self::review(RPI_Journal::require_job($data['token'] ?? null), $offset));
        }
        if (($data['confirm'] ?? false) !== true) throw new RuntimeException('Confirm the background rollback action.');
        return RPI_Journal::locked(static function () use ($action,$data) {
            $job = RPI_Journal::require_job($data['token'] ?? null);
            if ($action === 'start') {
                self::start($job,$data);
            } elseif ($action === 'stop') {
                if (!isset($job['rollback_run']['id']) || $job['rollback_run']['id'] !== ($data['id'] ?? null)) {
                    throw new RuntimeException('Refresh the current rollback before stopping it.',409);
                }
                if (self::active($job)) self::finish($job,'stopped','Stopped by the operator.');
            } else {
                throw new RuntimeException('Unknown rollback action.');
            }
            self::redact($job);
            return $job['rollback_run'];
        });
    }

    private static function start(array &$job, array $data): void {
        $pages = $data['pages'] ?? [];
        if (!is_array($pages) || !$pages || count($pages) !== (int)ceil($job['cursor']/self::PAGE)) {
            throw new RuntimeException('Review every receipt page before starting the rollback.',409);
        }
        $live = ($data['allow_live'] ?? false) === true;
        $drafts = ($data['trash_drafts'] ?? false) === true;
        $request = hash('sha256',serialize([array_values(array_column($pages,'seal')), $live, $drafts]));
        if (($job['rollback_run']['id'] ?? null) === $request) return;
        self::ready($job);
        $selected = 0;
        $inspection = 0;
        $plan = [];
        foreach ($pages as $index => $page) {
            $offset = count($plan)*self::PAGE;
            if (!is_array($page) || $index !== count($plan) || ($page['offset'] ?? null) !== $offset ||
                !is_string($page['kinds'] ?? null) || strlen($page['kinds']) !== min(self::PAGE,$job['cursor']-$offset) ||
                !preg_match('/^[ULDIS]+$/D',$page['kinds']) || !is_string($page['digest'] ?? null) ||
                !is_int($page['expires'] ?? null) || $page['expires'] <= time() || !is_string($page['seal'] ?? null) ||
                !hash_equals(self::seal($job,$page),$page['seal'])) {
                throw new RuntimeException('The review changed or expired. Review the import again.',409);
            }
            $kinds = $page['kinds'];
            $inspection += substr_count($kinds,'I');
            $selected += substr_count($kinds,'U') + ($live ? substr_count($kinds,'L') : 0) + ($drafts ? substr_count($kinds,'D') : 0);
            $plan[] = ['offset'=>$offset,'kinds'=>$kinds,'digest'=>$page['digest']];
        }
        if (!$selected) throw new RuntimeException('The selected scope has no eligible rows.',409);
        $key = bin2hex(random_bytes(20));
        // Queue first under the writer lock. A worker discards an orphan if the journal commit never happens.
        RPI_Work::stage($key,$job['token'],$plan);
        RPI_Work::transition($key,'foreground','rollback');
        unset($job['rollback_hashes']);
        $job['rollback_run'] = ['state'=>'queued','id'=>$request,'key'=>$key,'total'=>$job['cursor'],'remaining'=>$job['cursor'],
            'selected'=>$selected,'inspection'=>$inspection,'restored'=>0,'allow_live'=>$live,'trash_drafts'=>$drafts,'revision'=>$job['receipt_revision'] ?? 0];
        RPI_Journal::save($job);
    }

    private static function finish(array &$job, string $state, string $message): void {
        $job['rollback_run']['state'] = $state;
        $job['rollback_run']['message'] = $message;
        unset($job['rollback_hashes']);
        RPI_Journal::save($job);
        RPI_Work::remove($job['rollback_run']['key']);
    }

    /** The job table provides the scheduler and owner identity. The import journal owns progress and content receipts. */
    public static function advance(string $key, string $token): void {
        $job = RPI_Journal::find($token);
        if (!$job || !self::active($job) || $job['rollback_run']['key'] !== $key) {
            RPI_Work::remove($key);
            return;
        }
        $row = null;
        try {
            if (!current_user_can('manage_options')) throw new RuntimeException('The rollback owner no longer has administrator access.',403);
            if (!in_array($job['status'],['completed','stopped'],true) || !empty($job['pending'])) {
                throw new RuntimeException('Inspect the pending row before continuing recovery.',409);
            }
            $run = $job['rollback_run'];
            if (($job['receipt_revision'] ?? 0) !== $run['revision']+$run['restored']) throw new RuntimeException('An import receipt changed. Review the remaining rows again.',409);
            if (!$run['remaining']) {
                if ($run['restored'] !== $run['selected']) throw new RuntimeException('The number of confirmed restorations differs from the review.',409);
                self::finish($job,'finished','Processed every reviewed receipt.');
                return;
            }
            $page = RPI_Work::item($key,intdiv($run['remaining']-1,self::PAGE));
            if (!isset($job['rollback_hashes']) || $job['rollback_hashes']['offset'] !== $page['offset']) {
                $hashes = [];
                foreach (RPI_Journal::results($job,$page['offset'],self::PAGE) as $index => $receipt) {
                    if ($receipt['row'] !== $page['offset']+$index+2) throw new RuntimeException('Unexpected receipt order.',409);
                    if (str_contains('ULD',$page['kinds'][$index])) {
                        $snap = RPI_Recovery::receipt_snapshot($token,$receipt);
                        $hashes[$receipt['row']] = hash('sha256',serialize($snap));
                    }
                }
                if (!hash_equals($page['digest'],hash('sha256',serialize($hashes)))) throw new RuntimeException('A saved snapshot changed after review.',409);
                $job['rollback_hashes'] = ['offset'=>$page['offset'],'rows'=>$hashes];
            }
            // Skip a consecutive unselected suffix in one journal write. Recheck a selected row immediately before restoring it.
            while ($job['rollback_run']['remaining'] > $page['offset']) {
                $position = $job['rollback_run']['remaining']-1;
                $kind = $page['kinds'][$position-$page['offset']];
                if ($kind === 'U' || ($kind === 'L' && $run['allow_live']) || ($kind === 'D' && $run['trash_drafts'])) break;
                --$job['rollback_run']['remaining'];
            }
            RPI_Journal::save($job);
            if ($job['rollback_run']['remaining'] === $page['offset']) return;
            $row = $job['rollback_run']['remaining']+1;
            $snapshot = RPI_Journal::snapshot($token,$row);
            if (!hash_equals($job['rollback_hashes']['rows'][$row],hash('sha256',serialize($snapshot)))) throw new RuntimeException('The selected snapshot changed.',409);
            RPI_REST::rollback_locked(['token'=>$token,'row'=>$row,'confirm'=>true,'allow_live'=>$run['allow_live'],'trash_draft'=>$run['trash_drafts']],$key);
        } catch (RuntimeException $error) {
            if ($error->getCode() === 503) throw $error;
            $job = RPI_Journal::require_job($token);
            $job['rollback_run']['stopped_row'] = $job['pending']['row'] ?? $row;
            self::finish($job,'stopped',$error->getMessage());
        }
    }
}
