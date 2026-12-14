# Smart Parking Routing Prototype

This directory contains the original A* slot-selection and Dijkstra routing
prototype. Its scoring formula and Dijkstra priority queue are shared with
the FastAPI service in [parking_planner](../../parking_planner).

| Directory | Entry points and purpose |
| --- | --- |
| `engine/` | `make run` and the modules shared by the prototype CLI, API, and dashboard |
| `interfaces/` | `make api`, `make dashboard`, and `make simulator` |
| `tools/` | `make bootstrap` initializes and validates the prototype database |
| `tests/` | `make test-unit` and `make test-scenarios` |

`Makefile` and `manage.py` are the entry points. Use `make venv` and
`make install` to build a fresh local environment after moving a checkout.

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
schema owns operational history, and the FastAPI service receives
an explicit topology/state snapshot for each route calculation.

## Reference commands

Run these only after installing this prototype's dependencies and configuring
its `SMART_PARKING_DATABASE_URL`:

```sh
python -m pip install -r requirements.txt
make test
make test-unit
make test-scenarios
make api
make dashboard
```

The prototype writes its five JSON snapshots, API and dashboard logs, and PID
files to `algorithm/runtime/single_floor/`. It creates the directory when it first writes an
output. Set `SMART_PARKING_RUNTIME_DIR` to use a separate directory for a test
run. Relative paths are resolved from this prototype directory. Use the same
directory when starting, checking, or stopping the prototype processes.

See `docs/ARCHITECTURE.md`, `docs/INTEGRATION_CONTRACTS.md`, and
`docs/MEMORY_ARCHITECTURE.md` before changing the prototype.
