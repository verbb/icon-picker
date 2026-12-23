<?php

declare(strict_types=1);

// Feed Me isn't installed in the test environment. These are the parts of its field class that the integration uses.
namespace craft\feedme\base;

interface FieldInterface
{
}

abstract class Field
{
    public mixed $feedData = null;
    public mixed $field = null;
    public mixed $feed = null;

    public function fetchValue(): mixed
    {
        return $this->feedData;
    }
}
