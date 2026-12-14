# Project Memory

## Confirmed decisions

- The building has two parking floors.
- A* selects a compatible slot using combined cost; Dijkstra returns the
  drivable route.
- Ultrasonic sensors at intersections report obstacles and trigger rerouting.
- Drivers are public/anonymous and confirm their latest intersection.
- Operators authenticate through Laravel Blade.
- MQTT simulation precedes physical-device integration.
- PostgreSQL plus version-controlled documents is the MVP memory system.
- The operator copilot is read-only.

## Current state

The reference prototype already includes one-floor A*, Dijkstra, reroute,
PostgreSQL persistence, API validation, and tests. The main stack contains a
Laravel/FastAPI/EMQX/Redis/PostgreSQL Docker foundation. Integration and the
two-floor topology remain to be implemented.

## Open work

1. Enter the actual two-floor map into topology revisions.
2. Port pure routing logic into `algorithm/parking_planner` and prove parity.
3. Add the MQTT consumer, Reverb events, public route page, and dashboard.
