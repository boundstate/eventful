<?php

namespace boundstate\eventful;

use boundstate\eventful\behaviors\OccurrencesBehavior;
use boundstate\eventful\fields\EventDate as EventDateField;
use boundstate\eventful\gql\queries\Occurrences as OccurrencesGqlQuery;
use boundstate\eventful\gql\types\EventDate as EventDateType;
use boundstate\eventful\gql\types\EventDateInput;
use boundstate\eventful\gql\types\EventDateOccurrence;
use boundstate\eventful\gql\types\Occurrence as OccurrenceType;
use boundstate\eventful\models\Settings;
use boundstate\eventful\services\Events;
use boundstate\eventful\services\Exporter;
use boundstate\eventful\web\twig\Extension;
use boundstate\eventful\web\twig\variables\Cp;
use boundstate\eventful\web\twig\variables\Eventful as EventfulVariable;
use Craft;
use craft\base\Element;
use craft\base\Model;
use craft\base\Plugin;
use craft\db\Query;
use craft\elements\db\ElementQuery;
use craft\events\DefineBehaviorsEvent;
use craft\events\DefineMenuItemsEvent;
use craft\events\ModelEvent;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterGqlQueriesEvent;
use craft\events\RegisterGqlTypesEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\helpers\ElementHelper;
use craft\helpers\UrlHelper;
use craft\services\Fields;
use craft\services\Gql;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use yii\base\Event;

/**
 * Eventful plugin
 *
 * @method static Eventful getInstance()
 *
 * @property-read Events $events
 * @property-read Exporter $exporter
 * @property-read Settings $settings
 */
class Eventful extends Plugin
{
    public bool $hasCpSection = true;

    public bool $hasCpSettings = true;

    public string $schemaVersion = '1.1.1';

    public static function config(): array
    {
        return [
            'components' => [
                'events' => Events::class,
                'exporter' => Exporter::class,
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        $this->attachEventHandlers();

        // Any code that creates an element query or loads Twig should be deferred until
        // after Craft is fully initialized, to avoid conflicts with other plugins/modules
        Craft::$app->onInit(function (): void {
            Craft::$app->view->registerTwigExtension(
                new Extension(Craft::$app->view, Craft::$app->view->twig),
            );
        });
    }

    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
        $item['label'] = 'Events';

        return $item;
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings;
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->view->renderTemplate(
            'eventful/settings',
            ['settings' => $this->getSettings()]
        );
    }

    private function attachEventHandlers(): void
    {
        if (Craft::$app->request->isCpRequest) {
            // dynamic icon date number
            Craft::$app->view->registerJs(
                'document.querySelectorAll("[data-eventful-icon-date]").forEach(el => el.textContent = new Date().getDate())'
            );
        }

        // Custom routes
        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            function (RegisterUrlRulesEvent $e): void {
                $e->rules[
                    "$this->handle/<view:\w+>/<year:\d+>/<month:\d+>/<day:\d+>"
                ] = 'eventful/default/index';
                $e->rules[$this->handle] = 'eventful/default/index';
                $e->rules['<secret>.ics'] = 'eventful/default/calendar-ics';
            },
        );

        Event::on(CraftVariable::class, CraftVariable::EVENT_INIT, function (Event $e): void {
            /** @var CraftVariable $variable */
            $variable = $e->sender;

            // craft.eventful
            $variable->set('eventful', EventfulVariable::class);

            // Craft's timezone inputs, with the same options as the Event Date field
            if ($this->settings->replaceCraftTimezoneOptions) {
                $variable->set('cp', Cp::class);
            }
        });

        // Custom fields
        Event::on(Fields::class, Fields::EVENT_REGISTER_FIELD_TYPES, function (
            RegisterComponentTypesEvent $e,
        ): void {
            $e->types[] = EventDateField::class;
        });

        // GraphQL types (other than through a query, they're only loaded if registered)
        Event::on(Gql::class, Gql::EVENT_REGISTER_GQL_TYPES, function (RegisterGqlTypesEvent $e): void {
            $e->types[] = EventDateType::class;
            $e->types[] = EventDateInput::class;
            $e->types[] = EventDateOccurrence::class;
            $e->types[] = OccurrenceType::class;
        });

        // GraphQL queries
        Event::on(Gql::class, Gql::EVENT_REGISTER_GQL_QUERIES, function (RegisterGqlQueriesEvent $e): void {
            $e->queries = [...$e->queries, ...OccurrencesGqlQuery::getQueries()];
        });

        // Occurrence queries
        Event::on(
            ElementQuery::class,
            Query::EVENT_DEFINE_BEHAVIORS,
            function (DefineBehaviorsEvent $e): void {
                $e->behaviors['eventful.occurrences'] = OccurrencesBehavior::class;
            },
        );

        // Action menu
        Event::on(
            Element::class,
            Element::EVENT_DEFINE_ACTION_MENU_ITEMS,
            function (DefineMenuItemsEvent $e): void {
                /** @var Element $element */
                $element = $e->sender;

                if (
                    ! ElementHelper::isDraftOrRevision($element) &&
                    $this->events->findDateField($element)
                ) {
                    $e->items[] = [
                        'id' => "ical-{$element->id}",
                        'icon' => 'download',
                        'label' => 'Download iCal file',
                        'url' => UrlHelper::actionUrl('/eventful/default/ics', [
                            'elementId' => $element->id,
                        ]),
                    ];
                }
            },
        );

        // Increment sequence on events so it can be used when sending event updates
        Event::on(Element::class, Element::EVENT_BEFORE_SAVE, function (
            ModelEvent $e,
        ): void {
            /** @var Element $element */
            $element = $e->sender;
            if (
                ! ElementHelper::isDraftOrRevision($element) &&
                ! $element->firstSave &&
                ! $element->resaving &&
                ! $element->propagating &&
                $this->events->findDateField($element)
            ) {
                $this->events->updateICalendarSequence($element->id);
            }
        });

        // Increment sequence before deleting or restoring events, so cancellations have a higher sequence than the
        // last update, and updates after restoring have a higher sequence than the cancellation.
        // Not after deleting, because hard deleting the element also deletes its metadata.
        Event::on(Element::class, Element::EVENT_BEFORE_DELETE, $this->updateICalendarSequence(...));
        Event::on(Element::class, Element::EVENT_BEFORE_RESTORE, $this->updateICalendarSequence(...));
    }

    /**
     * Increments the iCalendar sequence of the event element that triggered the event.
     */
    private function updateICalendarSequence(ModelEvent $e): void
    {
        /** @var Element $element */
        $element = $e->sender;
        if (
            ! ElementHelper::isDraftOrRevision($element) &&
            $this->events->findDateField($element)
        ) {
            $this->events->updateICalendarSequence($element->id);
        }
    }
}
