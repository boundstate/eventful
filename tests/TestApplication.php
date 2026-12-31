<?php

namespace boundstate\eventful\tests;

use craft\i18n\Locale;
use craft\services\Config;
use craft\services\Elements;
use craft\services\Gql;
use craft\services\Sites;
use yii\console\Application;

/**
 * A lightweight console application that provides just enough of Craft's
 * application API (config, i18n, formatting, GraphQL types) for unit tests, without a database.
 */
class TestApplication extends Application
{
    public function getConfig(): Config
    {
        return $this->get('config');
    }

    public function getElements(): Elements
    {
        return $this->get('elements');
    }

    public function getGql(): Gql
    {
        return $this->get('gql');
    }

    public function getSites(): Sites
    {
        return $this->get('sites');
    }

    public function getFormattingLocale(): Locale
    {
        return $this->getI18n()->getLocaleById($this->language);
    }
}
