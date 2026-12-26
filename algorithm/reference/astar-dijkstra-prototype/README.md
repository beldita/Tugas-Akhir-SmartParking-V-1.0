# Smart Parking Routing Prototype

This directory contains the original A* slot-selection and Dijkstra routing
prototype supplied for the Smart Parking project. It is preserved as a
reference implementation while its production-safe parts are ported to
`../../app`.

## Current capabilities

- A* ranks compatible, available parking slots.
- Dijkstra calculates a route and excludes blocked edges.
- The simulator reroutes a vehicle when a sensor marks an upcoming edge as
  blocked.
- PostgreSQL-backed snapshots, a small HTTP API, Streamlit dashboard, and
  graph/scenario tests are available.

## Important boundary

The current map is a one-floor reference map and JSON files are compatibility
snapshots. They are not the production source of truth. The Laravel/PostgreSQL
schema owns operational history, and the FastAPI service in `../../app` receives
an explicit topology/state snapshot for each route calculation.

## Reference commands

Run these only after installing this prototype's dependencies and configuring
its `SMART_PARKING_DATABASE_URL`:

```sh
make test
make test-unit
make test-scenarios
make api
make dashboard
```

See `docs/ARCHITECTURE.md`, `docs/INTEGRATION_CONTRACTS.md`, and
`docs/MEMORY_ARCHITECTURE.md` before changing the prototype.
