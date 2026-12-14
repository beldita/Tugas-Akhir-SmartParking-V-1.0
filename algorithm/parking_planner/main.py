from fastapi import FastAPI

from .planner import plan_route
from .schemas import RoutePlanRequest


app = FastAPI(title="Smart Parking Route Planner", version="1.0.0")


@app.get("/")
def read_root():
    return {"status": "Operational", "module": "A* Slot Selection & Dijkstra Routing"}


@app.get("/health")
def health():
    return {"status": "ok"}


@app.post("/route-plans")
def create_route_plan(request: RoutePlanRequest):
    return plan_route(request)
