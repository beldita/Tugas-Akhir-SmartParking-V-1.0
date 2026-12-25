FROM docker.io/library/python:3.11-slim
WORKDIR /app
ENV PYTHONDONTWRITEBYTECODE=1
COPY algorithm/requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY algorithm/parking_planner/ ./parking_planner/
CMD ["uvicorn", "parking_planner.main:app", "--host", "0.0.0.0", "--port", "8001"]
