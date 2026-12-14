# Architecture

The production system has one authoritative operational store and two
specialised services:

```text
sensor/simulator -> EMQX -> Laravel consumer -> PostgreSQL + Redis
                                             |          |
                                             |          +-> Reverb -> browser
                                             v
                                      FastAPI route planner
```

Laravel owns topology, sensor history, route sessions, authorisation, and
operator/public web pages. PostgreSQL is the durable source of truth. Redis is
an expendable cache for active state. FastAPI is stateless: it receives a
topology revision and sensor snapshot, then returns an A* selection and a
Dijkstra route.

The files beside this document are a preserved reference prototype. Their
PostgreSQL tables and JSON snapshots must not become a second production source
of truth. Port pure routing logic and tests to `algorithm/parking_planner`; retain the
prototype unchanged until parity tests pass.

The final topology has two floors. Floor connectors such as a ramp are normal
directed edges, allowing the same Dijkstra implementation to route across
floors.
