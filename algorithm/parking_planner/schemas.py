from __future__ import annotations

from typing import Literal

from pydantic import BaseModel, Field, model_validator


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
    destination_node_id: str | None = None
    status: str
    vehicle_types: list[str] = Field(default_factory=list)
    length_m: float = Field(gt=0)
    width_m: float = Field(gt=0)
    slot_type: Literal["SMALL", "MEDIUM", "LARGE"] | None = None
    reserved_for_vehicle: bool = False


class Vehicle(BaseModel):
    vehicle_type: str
    length_m: float = Field(gt=0)
    width_m: float = Field(gt=0)


class AlgorithmParams(BaseModel):
    astar_heuristic_metric: Literal["manhattan", "euclidean", "zero"] = "manhattan"
    astar_heuristic_weight: float = Field(default=1.0, ge=0.0, le=10.0)
    astar_access_cost_weight: float = Field(default=1.0, ge=0.0, le=10.0)
    astar_fit_penalty_weight: float = Field(default=1.0, ge=0.0, le=10.0)
    astar_reservation_penalty: float = Field(default=1000.0, ge=0.0, le=100000.0)
    astar_graph_heuristic_mode: Literal["auto", "euclidean", "zero"] = "auto"
    dijkstra_edge_multiplier: float = Field(default=1.0, gt=0.0, le=10.0)


class RoutePlanRequest(BaseModel):
    topology_revision: str
    origin_node_id: str
    nodes: list[TopologyNode]
    edges: list[TopologyEdge]
    slots: list[ParkingSlot]
    blocked_edge_ids: list[str] = Field(default_factory=list)
    vehicle: Vehicle
    target_slot_id: str | None = None
    algorithm_params: AlgorithmParams = Field(default_factory=AlgorithmParams)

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
            if slot.destination_node_id is not None and slot.destination_node_id not in node_ids:
                raise ValueError(f"slot {slot.id} references an unknown destination node")
        return self
