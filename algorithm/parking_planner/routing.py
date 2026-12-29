"""Stateless routing primitives used by the FastAPI route-planning endpoint."""

from __future__ import annotations

from dataclasses import dataclass
from heapq import heappop, heappush
from math import hypot
from typing import Iterable


@dataclass(frozen=True)
class Node:
    id: str
    x: float
    y: float


@dataclass(frozen=True)
class Edge:
    id: str
    source: str
    target: str
    distance_m: float
    active: bool = True


def _graph(edges: Iterable[Edge], blocked_edge_ids: set[str]) -> dict[str, list[tuple[str, float, str]]]:
    graph: dict[str, list[tuple[str, float, str]]] = {}
    for edge in edges:
        if edge.active and edge.id not in blocked_edge_ids:
            graph.setdefault(edge.source, []).append((edge.target, edge.distance_m, edge.id))
    return graph


def dijkstra(origin: str, target: str, edges: Iterable[Edge], blocked_edge_ids: set[str]) -> tuple[float | None, list[str], list[str]]:
    return shortest_path(origin, target, _graph(edges, blocked_edge_ids))


def shortest_path(origin, target, graph):
    """Run the prototype's priority-queue Dijkstra on a directed graph."""
    queue = [(0.0, origin, [], [])]
    visited = set()
    while queue:
        cost, node, nodes, edge_ids = heappop(queue)
        if node in visited:
            continue
        visited.add(node)
        nodes = nodes + [node]
        if node == target:
            return cost, nodes, edge_ids
        for neighbor, distance, edge_id in graph.get(node, []):
            if neighbor not in visited:
                heappush(queue, (cost + distance, neighbor, nodes, edge_ids + [edge_id]))
    return None, [], []


def astar(
    origin: str,
    target: str,
    nodes: dict[str, Node],
    edges: Iterable[Edge],
    blocked_edge_ids: set[str],
    heuristic_mode: str = "auto",
) -> tuple[float | None, list[str]]:
    if origin not in nodes or target not in nodes:
        return None, []
    graph = _graph(edges, blocked_edge_ids)
    # Drawing coordinates may exaggerate a segment. In "auto" mode a zero
    # heuristic keeps the access cost correct for all destinations.
    if heuristic_mode == "zero":
        use_heuristic = False
    elif heuristic_mode == "euclidean":
        use_heuristic = True
    else:
        use_heuristic = all(
            hypot(nodes[source].x - nodes[neighbor].x, nodes[source].y - nodes[neighbor].y) <= distance
            for source, neighbors in graph.items()
            for neighbor, distance, _ in neighbors
        )
    queue: list[tuple[float, float, str, list[str]]] = [(0.0, 0.0, origin, [origin])]
    best: dict[str, float] = {origin: 0.0}
    while queue:
        _, travelled, current, path = heappop(queue)
        if current == target:
            return travelled, path
        if travelled > best.get(current, float("inf")):
            continue
        for neighbor, distance, _ in graph.get(current, []):
            candidate = travelled + distance
            if candidate < best.get(neighbor, float("inf")):
                best[neighbor] = candidate
                heuristic = (
                    hypot(nodes[neighbor].x - nodes[target].x, nodes[neighbor].y - nodes[target].y)
                    if use_heuristic else 0
                )
                heappush(queue, (candidate + heuristic, candidate, neighbor, path + [neighbor]))
    return None, []
