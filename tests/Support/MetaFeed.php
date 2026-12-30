<?php

namespace GeneroWP\ProductFeeds\Tests\Support;

use GeneroWP\ProductFeeds\Concerns\MetaFormat;
use GeneroWP\ProductFeeds\Models\PolylangFeed;

class MetaFeed extends PolylangFeed
{
    use MetaFormat;
}
