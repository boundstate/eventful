<?php

namespace boundstate\eventful\fields;

use boundstate\eventful\fields\conditions\EventDateFieldConditionRule;
use boundstate\eventful\gql\types\EventDate as EventDateType;
use boundstate\eventful\gql\types\EventDateInput;
use boundstate\eventful\helpers\DateHelper;
use boundstate\eventful\models\EventDate as EventDateModel;
use boundstate\eventful\web\assets\CpEventDateAsset;
use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\base\InputSchemaFieldInterface;
use craft\base\McpOutputFieldInterface;
use craft\base\PreviewableFieldInterface;
use craft\base\SortableFieldInterface;
use craft\db\Query;
use craft\db\Table;
use craft\elements\Entry;
use craft\helpers\Db;
use craft\i18n\Locale;
use craft\mcp\McpOutputContext;
use DateTime;
use DateTimeInterface;
use DateTimeZone;
use GraphQL\Type\Definition\Type;
use yii\db\Expression;
use yii\db\ExpressionInterface;
use yii\db\Schema;

class EventDate extends Field implements InputSchemaFieldInterface, McpOutputFieldInterface, PreviewableFieldInterface, SortableFieldInterface
{
    public static function displayName(): string
    {
        return 'Event Date';
    }

    public static function icon(): string
    {
        return 'calendar-days';
    }

    public static function dbType(): array
    {
        return [
            'start' => Schema::TYPE_DATETIME,
            'end' => Schema::TYPE_DATETIME,
            'timezone' => Schema::TYPE_STRING,
            'allDay' => Schema::TYPE_BOOLEAN,

            // recurrence
            'freq' => Schema::TYPE_STRING,
            'inDates' => Schema::TYPE_JSON,
            'exDates' => Schema::TYPE_JSON,
            'interval' => Schema::TYPE_INTEGER,
            'byDay' => Schema::TYPE_JSON,
            'byMonthDay' => Schema::TYPE_JSON,
            'ends' => Schema::TYPE_STRING,
            'count' => Schema::TYPE_INTEGER,
            'until' => Schema::TYPE_DATETIME,

            // denormalized for querying
            'firstStart' => Schema::TYPE_DATETIME,
            'lastEnd' => Schema::TYPE_DATETIME,
        ];
    }

    public static function phpType(): string
    {
        return sprintf('\\%s|null', EventDateModel::class);
    }

    /**
     * Events always have start and end times
     */
    const ALL_DAY_NEVER = 'never';

    /**
     * Events always last all day
     */
    const ALL_DAY_ALWAYS = 'always';

    /**
     * Authors choose whether each event lasts all day
     */
    const ALL_DAY_OPTIONAL = 'optional';

    public bool $allowNeverEnding = false;

    /**
     * Whether events last all day (one of the `ALL_DAY_*` constants)
     */
    public string $allDayMode = self::ALL_DAY_NEVER;

    public function __construct($config = [])
    {
        // fields saved before `allDayMode` existed have an `allDay` boolean setting
        if (array_key_exists('allDay', $config)) {
            $config['allDayMode'] ??= $config['allDay'] ? self::ALL_DAY_ALWAYS : self::ALL_DAY_NEVER;
            unset($config['allDay']);
        }

        parent::__construct($config);
    }

    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [
            'allDayMode',
            'in',
            'range' => [self::ALL_DAY_NEVER, self::ALL_DAY_ALWAYS, self::ALL_DAY_OPTIONAL],
        ];

        return $rules;
    }

    public function getElementValidationRules(): array
    {
        return [
            [
                function (ElementInterface $element): void {
                    /** @var EventDateModel $value */
                    $value = $element->getFieldValue($this->handle);
                    if (! $value->validate()) {
                        // prefix with the field name, since Craft's error summary doesn't
                        foreach ($value->getErrorSummary(false) as $error) {
                            $element->addError($this->handle, "{$this->getUiLabel()}: $error");
                        }
                    }
                },
            ],
        ];
    }

    /**
     * @param  ?EventDateModel  $value
     */
    public function serializeValue(
        mixed $value,
        ?ElementInterface $element,
    ): ?array {
        if (! $value) {
            return null;
        }

        $serialized = [
            'start' => Db::prepareDateForDb($value->start),
            'end' => Db::prepareDateForDb($value->end),
            'timezone' => $value->allDay
                ? DateHelper::systemTimezone()
                : $value->timezone,
            'allDay' => $value->allDay,

            // denormalized for querying
            'firstStart' => Db::prepareDateForDb($value->getFirstStartDate()),
            'lastEnd' => Db::prepareDateForDb($value->getLastEndDate()),
        ];

        if ($value->repeat && $value->freq) {
            $serialized['freq'] = $value->freq;
            $serialized['interval'] = $value->interval;
            $serialized['ends'] = $value->ends;

            if ($value->inDates !== []) {
                $serialized['inDates'] = $value->inDates;
            }

            if ($value->exDates !== []) {
                $serialized['exDates'] = $value->exDates;
            }

            if ($value->repeatsWeekly() || ($value->repeatsMonthly() && $value->byDay !== [])) {
                $serialized['byDay'] = $value->byDay;
            } elseif ($value->repeatsMonthly()) {
                $serialized['byMonthDay'] = $value->byMonthDay;
            }

            if ($value->repeatsForCount()) {
                $serialized['count'] = $value->count;
            } elseif ($value->repeatsUntil()) {
                $serialized['until'] = Db::prepareDateForDb($value->until);
            }
        }

        return $serialized;
    }

    public static function queryCondition(
        array $instances,
        mixed $value,
        array &$params,
    ): array|string|ExpressionInterface|false|null {
        // Plain values (e.g. ':notempty:' or ['or', '>= now', ':empty:']) are date params on the start date.
        // The base implementation compares them as JSON, and so checks for empty strings,
        // which MySQL refuses to compare with the start date's DATETIME cast.
        if (! is_array($value) || array_is_list($value)) {
            $valueSql = static::valueSql($instances);

            return $valueSql === null ? false : Db::parseDateParam($valueSql, $value);
        }

        $conditions = [];

        if (isset($value['inRange'])) {
            $start = $value['inRange'][0];
            if ($start instanceof DateTime) {
                $start = $start->format(DateTime::ATOM);
            }
            // a null end leaves the range open, for events that start any time after its start
            $end = $value['inRange'][1] ?? null;
            if ($end instanceof DateTime) {
                $end = $end->format(DateTime::ATOM);
            }

            if ($end !== null) {
                $conditions[] = Db::parseDateParam(
                    static::valueSql($instances, 'firstStart'),
                    "<= $end",
                );
            }
            $conditions[] = Db::parseDateParam(
                static::valueSql($instances, 'lastEnd'),
                ['or', ">= $start", ':empty:'],
            );
        }

        if (isset($value['lastEnd'])) {
            $conditions[] = Db::parseDateParam(
                static::valueSql($instances, 'lastEnd'),
                $value['lastEnd'],
            );
        }

        if (isset($value['firstStart'])) {
            $conditions[] = Db::parseDateParam(
                static::valueSql($instances, 'firstStart'),
                $value['firstStart'],
            );
        }

        if (isset($value['repeats'])) {
            $conditions[] = Db::parseParam(
                self::storedValueSql($instances, 'freq'),
                $value['repeats'] ? 'not :empty:' : ':empty:',
            );
        }

        if (isset($value['allDay'])) {
            $conditions[] = Db::parseBooleanParam(
                self::storedValueSql($instances, 'allDay'),
                (bool) $value['allDay'],
                false,
                Schema::TYPE_JSON,
            );
        }

        if ($conditions !== []) {
            return ['and', ...$conditions];
        }

        return parent::queryCondition($instances, $value, $params);
    }

    /**
     * Unlike `valueSql()`, this is null when the key isn't stored, rather than falling back to the whole value
     * (`freq` is only stored for repeating events, and `allDay` wasn't stored by older versions).
     *
     * @param  static[]  $instances
     */
    private static function storedValueSql(array $instances, string $key): string
    {
        $qb = Craft::$app->getDb()->getQueryBuilder();
        $valuesSql = array_map(
            fn (self $field) => $qb->jsonExtract('elements_sites.content', [$field->layoutElement->uid, $key]),
            array_filter($instances, fn (self $field): bool => isset($field->layoutElement)),
        );

        return match (count($valuesSql)) {
            0 => 'NULL',
            1 => reset($valuesSql),
            default => sprintf('COALESCE(%s)', implode(',', $valuesSql)),
        };
    }

    public function getElementConditionRuleType(): array|string|null
    {
        return EventDateFieldConditionRule::class;
    }

    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        return $this->normalizeValueInternal($value, false);
    }

    public function normalizeValueFromRequest(mixed $value, ?ElementInterface $element): mixed
    {
        return $this->normalizeValueInternal($value, true);
    }

    public function getSortOption(): array
    {
        return [
            'label' => Craft::t('site', $this->name),
            'orderBy' => $this->getValueSql('start'),
            'attribute' => isset($this->layoutElement->handle)
                ? "fieldInstance:{$this->layoutElement->uid}"
                : "field:$this->uid",
        ];
    }

    public function getPreviewHtml(
        mixed $value,
        ElementInterface $element,
    ): string {
        if (! $value) {
            return '';
        }

        $formatter = Craft::$app->getFormatter();

        if ($value->allDay) {
            // all day events are dates without times, so they aren't converted to the user's timezone
            $formatter = clone $formatter;
            $formatter->timeZone = $value->start->getTimezone()->getName();

            return $formatter->asDate($value->start, Locale::LENGTH_MEDIUM);
        }

        return $formatter->asDatetime($value->start, Locale::LENGTH_SHORT);
    }

    public function previewPlaceholderHtml(
        mixed $value,
        ?ElementInterface $element,
    ): string {
        return $this->getPreviewHtml(
            $value ??
                new EventDateModel([
                    'allDay' => $this->allDayMode === self::ALL_DAY_ALWAYS,
                    'start' => new DateTime,
                ]),
            $element ?? new Entry,
        );
    }

    public function getInputHtml(
        mixed $value,
        ?ElementInterface $element = null,
    ): string {
        return $this->inputHtmlInternal($value);
    }

    public function getStaticHtml(mixed $value, ElementInterface $element): string
    {
        return $this->inputHtmlInternal($value, true);
    }

    public function getSettingsHtml(): string
    {
        return Craft::$app
            ->getView()
            ->renderTemplate('eventful/fields/EventDate/settings', [
                'field' => $this,
            ]);
    }

    private function inputHtmlInternal(mixed $value, bool $static = false): string
    {
        $view = Craft::$app->view;
        $id = $this->getInputId();

        $freqOptions = [
            ['label' => 'day', 'value' => EventDateModel::FREQ_DAILY],
            ['label' => 'week', 'value' => EventDateModel::FREQ_WEEKLY],
            ['label' => 'month', 'value' => EventDateModel::FREQ_MONTHLY],
            ['label' => 'year', 'value' => EventDateModel::FREQ_YEARLY],
        ];

        $dayOptions = [
            ['label' => 'S', 'value' => 'SU'],
            ['label' => 'M', 'value' => 'MO'],
            ['label' => 'T', 'value' => 'TU'],
            ['label' => 'W', 'value' => 'WE'],
            ['label' => 'T', 'value' => 'TH'],
            ['label' => 'F', 'value' => 'FR'],
            ['label' => 'S', 'value' => 'SA'],
        ];

        $locale = Craft::$app->getUser()->getIdentity()->getPreferredLocale();

        $view->registerAssetBundle(CpEventDateAsset::class);
        $view->registerJsWithVars(
            fn ($inputId, $inputName, $locale): string => <<<JS
            new Craft.Eventful.Input($inputId, $inputName, $locale);
            JS
            ,
            [
                $view->namespaceInputId($id),
                $view->namespaceInputName($this->handle),
                $locale,
            ],
        );

        $value ??= new EventDateModel(['allDay' => $this->allDayMode === self::ALL_DAY_ALWAYS]);

        return $view->renderTemplate('eventful/fields/EventDate/input', [
            'id' => $id,
            'name' => $this->handle,
            'value' => $value,
            'field' => $this,
            'freqOptions' => $freqOptions,
            'dayOptions' => $dayOptions,
            'timezoneOptions' => $this->timezoneOptions($value),
            'readonly' => $static,
        ]);
    }

    /**
     * Returns the timezone options, with the likeliest ones first, followed by all of them.
     * The browser's timezone is suggested by the JS.
     */
    private function timezoneOptions(EventDateModel $value): array
    {
        $suggestions = array_unique(array_filter([
            $value->timezone,
            // the user's preferred timezone (or the system timezone), which new events default to
            Craft::$app->getTimeZone(),
            DateHelper::systemTimezone(),
            ...$this->mostUsedTimezones(),
        ]));

        $suggested = [];
        $others = [];
        foreach (DateHelper::timezoneOptions($value->start) as $option) {
            $index = array_search($option['value'], $suggestions, true);
            if ($index === false) {
                $others[] = $option;
            } else {
                $suggested[$index] = $option;
            }
        }
        ksort($suggested);

        return [
            // so a new event doesn't select the first option, before the JS selects its default
            ['label' => '', 'value' => null],
            ['optgroup' => 'Suggested'],
            ...$suggested,
            ['optgroup' => 'All timezones'],
            ...$others,
        ];
    }

    /**
     * Returns the timezones most used by other events with this field.
     *
     * @return string[]
     */
    private function mostUsedTimezones(int $limit = 3): array
    {
        if (! isset($this->layoutElement)) {
            return [];
        }

        $timezoneSql = self::storedValueSql([$this], 'timezone');

        return (new Query)
            ->select(['timezone' => $timezoneSql])
            ->from(['elements_sites' => Table::ELEMENTS_SITES])
            ->innerJoin(['elements' => Table::ELEMENTS], '[[elements.id]] = [[elements_sites.elementId]]')
            ->where([
                'elements.fieldLayoutId' => $this->layoutElement->getLayout()->id,
                'elements.dateDeleted' => null,
                'elements.revisionId' => null,
            ])
            ->andWhere(['not', [$timezoneSql => null]])
            ->groupBy($timezoneSql)
            ->orderBy(new Expression('COUNT(*) DESC'))
            ->limit($limit)
            ->column();
    }

    private function normalizeValueInternal(mixed $value, bool $fromRequest): ?EventDateModel
    {
        if ($value instanceof EventDateModel) {
            // already normalized
            return $value;
        }

        if (! $value || ! is_array($value)) {
            return null;
        }

        $value['allDay'] = match ($this->allDayMode) {
            self::ALL_DAY_ALWAYS => true,
            self::ALL_DAY_OPTIONAL => (bool) ($value['allDay'] ?? false),
            default => false,
        };
        $value['allowNeverEnding'] = $this->allowNeverEnding;

        if ($fromRequest) {
            // every input is posted (the ones that don't apply are only hidden), but all day events
            // only use the dates (in the system timezone, rather than the one selected),
            // and timed events only use the start date (the end time is on the same or next day)
            if ($value['allDay']) {
                unset($value['timezone']);
                foreach (['start', 'end'] as $attribute) {
                    if (is_array($value[$attribute] ?? null)) {
                        unset($value[$attribute]['time']);
                        $value[$attribute]['timezone'] = DateHelper::systemTimezone();
                    }
                }
            } elseif (is_array($value['end'] ?? null)) {
                unset($value['end']['date']);
            }
        }

        if (! $fromRequest) {
            // from database, or set directly (e.g. by MCP)

            // all day events are in the system timezone, and are stored with it
            if ($value['allDay'] && empty($value['timezone'])) {
                $value['timezone'] = DateHelper::systemTimezone();
            }

            // infer properties that aren't stored in database
            if (! empty($value['freq'])) {
                $value['repeat'] = true;
            }

            // unset denormalized properties
            unset($value['firstStart']);
            unset($value['lastEnd']);
        }

        return new EventDateModel($value);
    }

    public function getContentGqlType(): Type|array
    {
        return EventDateType::getType();
    }

    public function getContentGqlMutationArgumentType(): Type|array
    {
        return [
            'name' => $this->handle,
            'type' => EventDateInput::getType(),
            'description' => $this->instructions,
        ];
    }

    public function getInputSchema(): array
    {
        $weekday = 'MO|TU|WE|TH|FR|SA|SU';
        $date = [
            'type' => 'string',
            'pattern' => '^\\d{4}-\\d{2}-\\d{2}$',
        ];

        $properties = [
            'start' => [
                'type' => 'string',
                // a time must have a UTC offset, since a time without one would be read as UTC, not in `timezone`
                'pattern' => '^\\d{4}-\\d{2}-\\d{2}(T\\d{2}:\\d{2}:\\d{2}(Z|[+-]\\d{2}:\\d{2}))?$',
                'description' => match ($this->allDayMode) {
                    self::ALL_DAY_ALWAYS => 'The first day of the event, such as 2026-11-22.',
                    self::ALL_DAY_OPTIONAL => 'When the event starts: an ISO 8601 date and time with its UTC offset, such as 2026-11-22T10:00:00-05:00, or just the date (2026-11-22) for an all day event.',
                    default => 'When the event starts: an ISO 8601 date and time with its UTC offset, such as 2026-11-22T10:00:00-05:00.',
                },
            ],
            'end' => [
                'type' => 'string',
                'pattern' => '^\\d{4}-\\d{2}-\\d{2}(T\\d{2}:\\d{2}:\\d{2}(Z|[+-]\\d{2}:\\d{2}))?$',
                'description' => match ($this->allDayMode) {
                    self::ALL_DAY_ALWAYS => 'The last day of the event (inclusive), such as 2026-11-23. Defaults to the start day.',
                    self::ALL_DAY_OPTIONAL => 'When the first occurrence ends, in the same format as `start`. For an all day event, its last day (inclusive), which defaults to the start day. For a timed event, defaults to an hour after the start.',
                    default => 'When the first occurrence ends, in the same format as `start`. Defaults to an hour after the start.',
                },
            ],
            'timezone' => [
                'type' => 'string',
                'enum' => DateTimeZone::listIdentifiers(),
                'description' => $this->allDayMode === self::ALL_DAY_ALWAYS
                    ? 'Ignored, since all day events are in the system time zone.'
                    : 'The IANA time zone the event takes place in, such as America/Toronto. Times are shown, and repeat, in this time zone.'
                        .($this->allDayMode === self::ALL_DAY_OPTIONAL ? ' Required unless `allDay` is true.' : ''),
            ],
        ];

        if ($this->allDayMode === self::ALL_DAY_OPTIONAL) {
            $properties['allDay'] = [
                'type' => 'boolean',
                'description' => 'Whether the event lasts all day, in which case `start` and `end` are dates without times.',
            ];
        }

        $properties += [
            'freq' => [
                'type' => ['string', 'null'],
                'enum' => [
                    EventDateModel::FREQ_DAILY,
                    EventDateModel::FREQ_WEEKLY,
                    EventDateModel::FREQ_MONTHLY,
                    EventDateModel::FREQ_YEARLY,
                    null,
                ],
                'description' => 'How often the event repeats. Omit, or null, for an event that doesn’t repeat, and the other repeat properties are ignored.',
            ],
            'interval' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'Repeats every this many days, weeks, months or years. Defaults to 1.',
            ],
            'byDay' => [
                'type' => 'array',
                'items' => ['type' => 'string', 'pattern' => "^(-?[1-5])?($weekday)$"],
                'description' => 'For WEEKLY (required), the weekdays it repeats on, such as ["MO", "WE"]. For MONTHLY, a single nth weekday of the month instead of `byMonthDay`, such as ["2TU"] for the second Tuesday or ["-1FR"] for the last Friday.',
            ],
            'byMonthDay' => [
                'type' => 'array',
                'items' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 31],
                'maxItems' => 1,
                'description' => 'For MONTHLY, the day of the month it repeats on, such as [15]. Defaults to the start\'s day.',
            ],
            'ends' => [
                'type' => $this->allowNeverEnding ? ['string', 'null'] : 'string',
                'enum' => [
                    EventDateModel::ENDS_COUNT,
                    EventDateModel::ENDS_UNTIL,
                    ...($this->allowNeverEnding ? [null] : []),
                ],
                'description' => 'How a repeating event ends: after `count` occurrences, or on the `until` date.'
                    .($this->allowNeverEnding ? ' Omit, or null, to repeat forever.' : ' Required when it repeats.'),
            ],
            'count' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'When `ends` is count, the number of occurrences, including the first.',
            ],
            'until' => [
                ...$date,
                'description' => 'When `ends` is until, the last day it can occur on (inclusive), such as 2027-06-30.',
            ],
            'inDates' => [
                'type' => 'array',
                'items' => $date,
                'description' => 'Extra days it also occurs on, at the same time as the start, such as ["2026-12-24"].',
            ],
            'exDates' => [
                'type' => 'array',
                'items' => $date,
                'description' => 'Days it doesn’t occur on, such as ["2026-12-25"].',
            ],
        ];

        return [
            'type' => 'object',
            'description' => 'When the event takes place, and how it repeats. Set the whole value: properties that are left out are cleared.',
            'properties' => $properties,
            'required' => $this->allDayMode === self::ALL_DAY_NEVER ? ['start', 'timezone'] : ['start'],
            'additionalProperties' => false,
        ];
    }

    /**
     * Returns the value in the same format as {@see getInputSchema()}, so it can be read, changed and sent back.
     */
    public function getMcpValue(mixed $value, ElementInterface $element, McpOutputContext $context): ?array
    {
        if (! $value instanceof EventDateModel || ! $value->start instanceof DateTime) {
            return null;
        }

        $format = $value->allDay ? 'Y-m-d' : DateTimeInterface::ATOM;
        $mcpValue = [
            'start' => $value->start->format($format),
            'end' => $value->end?->format($format),
            'timezone' => $value->allDay ? DateHelper::systemTimezone() : $value->timezone,
        ];

        if ($this->allDayMode === self::ALL_DAY_OPTIONAL) {
            $mcpValue['allDay'] = $value->allDay;
        }

        if ($value->repeat && $value->freq) {
            $mcpValue['freq'] = $value->freq;
            $mcpValue['interval'] = $value->interval;

            if ($value->repeatsWeekly() || ($value->repeatsMonthly() && $value->byDay !== [])) {
                $mcpValue['byDay'] = array_values($value->byDay);
            } elseif ($value->repeatsMonthly() && $value->byMonthDay !== []) {
                $mcpValue['byMonthDay'] = array_map(intval(...), array_values($value->byMonthDay));
            }

            if ($value->repeatsForCount()) {
                $mcpValue['ends'] = $value->ends;
                $mcpValue['count'] = $value->count;
            } elseif ($value->repeatsUntil() && $value->until instanceof DateTime) {
                $mcpValue['ends'] = $value->ends;
                $mcpValue['until'] = $value->until->format('Y-m-d');
            }

            if ($value->inDates !== []) {
                $mcpValue['inDates'] = array_values($value->inDates);
            }

            if ($value->exDates !== []) {
                $mcpValue['exDates'] = array_values($value->exDates);
            }
        }

        return array_filter($mcpValue, fn (mixed $v): bool => $v !== null);
    }
}
