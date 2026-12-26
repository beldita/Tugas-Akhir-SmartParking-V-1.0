.PHONY: install install-dev run test lint format check

PYTHON ?= python3

install:
	$(PYTHON) -m pip install -r requirements.txt

install-dev:
	$(PYTHON) -m pip install -r requirements-dev.txt

run:
	$(PYTHON) -m uvicorn app.main:app --host 0.0.0.0 --port 8001

test:
	$(PYTHON) -m unittest discover -s tests -p "test_*.py"

lint:
	$(PYTHON) -m flake8 app tests
	$(PYTHON) -m black --check app tests
	$(PYTHON) -m isort --check-only app tests

format:
	$(PYTHON) -m black app tests
	$(PYTHON) -m isort app tests

check: lint test
