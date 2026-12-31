---
icon: simple/graphql
---

# GraphQL

Event date fields are available in [Craft's GraphQL API](https://craftcms.com/docs/5.x/development/graphql.html).
For example, if entries in a `meetings` section have an event date field with the handle `eventDate`:

```graphql
{
  entries(section: "meetings", eventDate: ":notempty:") {
    title
    ... on meeting_Entry {
      eventDate {
        start
        end
        allDay
        repeatDescription
        nextOccurrence {
          start
        }
        occurrences(from: "2026-07-01", to: "2026-07-31") {
          start
          end
        }
      }
    }
  }
}
```

!!! note ""

    The `eventDate` argument accepts the same values as [Craft's date fields](https://craftcms.com/docs/5.x/reference/field-types/date-time.html#querying-elements-with-date-fields),
    but only checks the start date entered in the field. To find upcoming events, including those that repeat,
    [query their occurrences](#querying-occurrences) instead.

See the `EventfulEventDate` type in the GraphiQL IDE (**GraphQL** → **GraphiQL** in the control panel) for all the fields and arguments.

!!! tip ""

    All day events last from midnight to 23:59:59 in the system time zone. Display only their dates,
    without converting them to another time zone, or they could appear on the wrong day.

Mutations can't set event dates yet, only clear them with `null`.

## Querying occurrences

To list the occurrences of all your events sorted together (e.g. for a calendar), use the `eventfulOccurrences` query:

```graphql
{
  eventfulOccurrences(
    sources: ["entry:meetings:meeting"]
    from: "2026-07-01"
    to: "2026-07-31"
  ) {
    start
    end
    element {
      title
      ... on EntryInterface {
        url
      }
    }
  }
}
```

It works like an [occurrence query](event-queries.md#occurrence-queries) in Twig. For example, to list the next 3 events,
use `eventfulOccurrences(onePerEvent: true, limit: 3)`. For pagination, use `limit` and `offset`,
and get the total with `eventfulOccurrenceCount`.

!!! note ""

    Unlike in Twig, a `to` date without a time includes that whole day,
    and `now` is the only relative date you can use.
