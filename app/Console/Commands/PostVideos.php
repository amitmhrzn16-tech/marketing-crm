<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\MetaPosts;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;

class PostVideos extends Command implements Isolatable
{
    protected $signature = 'crm:post-videos';

    protected $description = 'Post the approved videos whose time has come';

    public function handle(MetaPosts $posts): int
    {
        $this->info($posts->postDue().' moved on.');

        return self::SUCCESS;
    }
}
