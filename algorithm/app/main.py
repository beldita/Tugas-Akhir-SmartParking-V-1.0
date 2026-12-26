"""Stateless routing API consumed by the Laravel application."""

from __future__ import annotations

from fastapi import FastAPI
from pydantic import BaseModel, Field, model_validator

from .routing import Edge, Node, astar, dijkstra

app = FastAPI(
    title="Smart Parking Routing Engine",
    version="1.0.0",
    description="A* compatible-slot selection followed by Dijkstra route calculation.",
)


class TopologyNode(BaseModel):
    id: str
    x: float
    y: float


class TopologyEdge(BaseModel):
    id: str
    source: str
    target: str
    distance_m: float = Field(gt=0)
    active: bool = True


class ParkingSlot(BaseModel):
    id: str
    anchor_node_id: str
    status: str
    vehicle_types: list[str] = Field(default_factory=list)
    length_m: float = Field(gt=0)
    width_m: float = Field(gt=0)


class Vehicle(BaseModel):
    vehicle_type: str
    length_m: float = Field(gt=0)
    width_m: float = Field(gt=0)


class RoutePlanRequest(BaseModel):
    topology_revision: str
    origin_node_id: str
    nodes: list[TopologyNode]
    edges: list[TopologyEdge]
    slots: list[ParkingSlot]
    blocked_edge_ids: list[str] = Field(default_factory=list)
    vehicle: Vehicle

    @model_validator(mode="after")
    def topology_references_exist(self):
        node_ids = {node.id for node in self.nodes}
        if self.origin_node_id not in node_ids:
            raise ValueError("origin_node_id is not present in nodes")
        for edge in self.edges:
            if edge.source not in node_ids or edge.target not in node_ids:
                raise ValueError(f"edge {edge.id} references an unknown node")
        for slot in self.slots:
            if slot.anchor_node_id not in node_ids:
                raise ValueError(f"slot {slot.id} references an unknown anchor node")
        return self


class RoutePathRequest(BaseModel):
    topology_revision: str
    origin_node_id: str
    target_node_id: str
    nodes: list[TopologyNode]
    edges: list[TopologyEdge]
    blocked_edge_ids: list[str] = Field(default_factory=list)

    @model_validator(mode="after")
    def topology_references_exist(self):
        node_ids = {node.id for node in self.nodes}
        if self.origin_node_id not in node_ids or self.target_node_id not in node_ids:
            raise ValueError("origin_node_id and target_node_id must be present in nodes")
        if any(edge.source not in node_ids or edge.target not in node_ids for edge in self.edges):
            raise ValueError("an edge references an unknown node")
        return self


@app.get("/", tags=["service"])
def read_root():
    return {"status": "operational", "module": "A* Slot Selection & Dijkstra Routing"}


@app.get("/health", tags=["service"])
def health():
    return {"status": "ok"}


@app.post("/route-plans", tags=["routing"])
def create_route_plan(request: RoutePlanRequest):
    """Select the nearest compatible available slot and calculate its route."""
    nodes = {node.id: Node(node.id, node.x, node.y) for node in request.nodes}
    edges = [
        Edge(edge.id, edge.source, edge.target, edge.distance_m, edge.active)
        for edge in request.edges
    ]
    blocked = set(request.blocked_edge_ids)
    candidates = []
    for slot in request.slots:
        compatible_type = (
            not slot.vehicle_types or request.vehicle.vehicle_type in slot.vehicle_types
        )
        compatible_size = (
            request.vehicle.length_m <= slot.length_m and request.vehicle.width_m <= slot.width_m
        )
        if slot.status != "AVAILABLE" or not compatible_type or not compatible_size:
            continue
        cost, _ = astar(request.origin_node_id, slot.anchor_node_id, nodes, edges, blocked)
        if cost is not None:
            candidates.append(
                {"slot_id": slot.id, "anchor_node_id": slot.anchor_node_id, "astar_score": cost}
            )
    candidates.sort(key=lambda candidate: (candidate["astar_score"], candidate["slot_id"]))
    if not candidates:
        return {
            "status": "NO_ROUTE",
            "topology_revision": request.topology_revision,
            "blocked_edge_ids": sorted(blocked),
            "candidates": [],
            "message": "No compatible, reachable parking slot is available.",
        }
    winner = candidates[0]
    route_cost, route_nodes, route_edge_ids = dijkstra(
        request.origin_node_id, winner["anchor_node_id"], edges, blocked
    )
    if route_cost is None:
        return {
            "status": "NO_ROUTE",
            "topology_revision": request.topology_revision,
            "blocked_edge_ids": sorted(blocked),
            "candidates": candidates,
            "message": "The selected slot is no longer reachable.",
        }
    return {
        "status": "SUCCESS",
        "topology_revision": request.topology_revision,
        "selected_slot_id": winner["slot_id"],
        "astar_score": winner["astar_score"],
        "candidates": candidates,
        "route": {"nodes": route_nodes, "edge_ids": route_edge_ids, "total_cost_m": route_cost},
        "blocked_edge_ids": sorted(blocked),
    }


@app.post("/route-paths", tags=["routing"])
def create_route_path(request: RoutePathRequest):
    """Calculate a Dijkstra path to an already-reserved parking slot."""
    edges = [
        Edge(edge.id, edge.source, edge.target, edge.distance_m, edge.active)
        for edge in request.edges
    ]
    blocked = set(request.blocked_edge_ids)
    cost, nodes, edge_ids = dijkstra(request.origin_node_id, request.target_node_id, edges, blocked)
    if cost is None:
        return {
            "status": "NO_ROUTE",
            "topology_revision": request.topology_revision,
            "blocked_edge_ids": sorted(blocked),
            "message": "The requested destination is unreachable.",
        }
    return {
        "status": "SUCCESS",
        "topology_revision": request.topology_revision,
        "route": {"nodes": nodes, "edge_ids": edge_ids, "total_cost_m": cost},
        "blocked_edge_ids": sorted(blocked),
    }
