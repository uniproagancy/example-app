<?php

namespace App\Console\Commands;

use App\Services\Facebook\PagePublisher;
use Illuminate\Console\Command;

class PostToFacebookPage extends Command
{
    protected $signature = 'facebook:post
                            {--now : post right away, ignoring the posting time and today\'s run}
                            {--count= : how many products to post with --now}';

    protected $description = 'Post the next selected products to the Facebook page';

    public function handle(PagePublisher $publisher): int
    {
        if (! $publisher->configured()) {
            $this->error('FACEBOOK_PAGE_ID and FACEBOOK_PAGE_TOKEN are both required.');

            return self::FAILURE;
        }

        $result = $this->option('now')
            ? $publisher->postNext(max(1, (int) ($this->option('count') ?: 1)))
            : $publisher->runDaily();

        $this->line("posted {$result['posted']}, failed {$result['failed']}, skipped {$result['skipped']}");

        return $result['failed'] > 0 && $result['posted'] === 0 ? self::FAILURE : self::SUCCESS;
    }
}
