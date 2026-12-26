# Integration Contracts

## Sensor telemetry

Publish telemetry to `smart-parking/{site}/sensors/{sensorCode}/telemetry`.
Every message requires a stable UUID `event_id`, `sensor_type`, `status`, and
an ISO-8601 `observed_at` timestamp. It may contain `node_code`, `slot_code`,
and `blocked_edge_codes`.

```json
{
  "event_id": "7b6f04a5-03ff-4931-9830-985cd664c71b",
  "sensor_type": "INTERSECTION_OBSTACLE",
  "status": "BLOCKED",
  "node_code": "L1-N2",
  "blocked_edge_codes": ["L1-N2-L1-N4"],
  "observed_at": "2026-10-17T09:00:00Z"
}
```

`event_id` makes ingestion idempotent. Older observations are retained for
audit but never replace a newer active state.

## Route planner

`POST /route-plans` accepts `origin_node_id`, vehicle dimensions/type, a
topology revision, active nodes/edges/slots, and blocked edge IDs. It returns
the selected slot, ranked candidates, Dijkstra path, route cost, blocked edges,
and the topology revision used. A `NO_ROUTE` result is valid business output.

The route plan is calculated from the latest confirmed intersection. If a
selected slot is unreachable after a sensor event, Laravel first tries Dijkstra
to that slot; it then asks for a new slot only when necessary, recording both
route revisions atomically.

## Realtime events

Laravel broadcasts route changes to the public token-scoped route channel and
operational changes to the authenticated operator channel. Events contain no
driver identity, plate, or account data.
