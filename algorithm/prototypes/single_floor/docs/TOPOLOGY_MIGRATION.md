# Two-floor Topology Migration

The prototype writes its one-floor map snapshot to
`algorithm/runtime/single_floor/parking_map.json`. The Laravel integration uses its
own managed topology.
Each supplied physical-map item is mapped as follows:

| Physical item | Stored entity |
| --- | --- |
| Level/area | `parking_floors` |
| Intersection, entry, ramp endpoint | `parking_nodes` |
| Drivable segment | `parking_edges` |
| Parking bay | `parking_slots` |
| Ultrasonic device | `sensors` |

Every node and edge has a stable code. A ramp has two connector nodes and one
or more directed edges with its actual travel cost. Coordinates are drawing
coordinates for the web map, not GPS coordinates. Importing a changed map
creates a topology revision; existing route revisions retain the revision they
were computed against.
