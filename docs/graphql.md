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

See the `EventfulEventDate` type in the GraphiQL IDE (**GraphQL** → **GraphiQL** in the control panel) for all the fields and arguments.

!!! tip ""

    All day events last from midnight to 23:59:59 in the system time zone. Display only their dates,
    without converting them to another time zone, or they could appear on the wrong day.

## Filtering by event date

The field's argument accepts the same values as
[Craft's date fields](https://craftcms.com/docs/5.x/reference/field-types/date-time.html#querying-elements-with-date-fields).
They only check the start date entered in the field, so `">= now"` leaves out repeating events that have already started,
even if they have more occurrences.
