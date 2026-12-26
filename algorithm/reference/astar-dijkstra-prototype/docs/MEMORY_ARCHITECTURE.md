# Memory Architecture

## Layers

- **Working:** Redis caches current sensor/route state and may be discarded.
- **Operational temporal memory:** PostgreSQL stores immutable sensor events,
  validity periods, topology revisions, route sessions, and route revisions.
- **Knowledge memory:** version-controlled Markdown in `docs/` records
  approved operational knowledge and implementation decisions.

## Temporal rules

`sensor_events` is append-only and deduplicated by `event_id`. A new accepted
observation closes the prior `sensor_state_periods.valid_until` and opens a new
period. Late events remain in history but cannot replace the active period.
Each `route_revisions` record stores its topology revision and sensor snapshot
time, allowing the operator to explain a historical routing decision.

## Copilot boundary

The future operator copilot reads curated documents and read-only historical
queries. It may recommend action, but cannot publish MQTT messages, mutate
routes, or update sensor state. Vehicle data is limited to anonymous session
IDs and vehicle properties; plates and driver identities are not retained.
