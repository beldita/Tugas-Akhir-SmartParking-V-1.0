

.PHONY: help venv install install-dev run api dashboard simulator bootstrap db-reset db-up db-down db-logs test test-unit test-scenarios lint format check clean start-all stop-all status-all

PYTHON ?= python3

.DEFAULT_GOAL := help

help:
	@$(PYTHON) manage.py

venv:
	@$(PYTHON) manage.py venv

install:
	@$(PYTHON) manage.py install

install-dev:
	@$(PYTHON) manage.py install-dev

start-all:
	@$(PYTHON) manage.py start-all

stop-all:
	@$(PYTHON) manage.py stop-all

status-all:
	@$(PYTHON) manage.py status-all

run:
	@$(PYTHON) manage.py run

api:
	@$(PYTHON) manage.py api

dashboard:
	@$(PYTHON) manage.py dashboard

simulator:
	@$(PYTHON) manage.py simulator

bootstrap:
	@$(PYTHON) manage.py bootstrap

db-reset:
	@$(PYTHON) manage.py db-reset

db-up:
	@$(PYTHON) manage.py db-up

db-down:
	@$(PYTHON) manage.py db-down

db-logs:
	@$(PYTHON) manage.py db-logs

test:
	@$(PYTHON) manage.py test

test-unit:
	@$(PYTHON) -m unittest discover -s tests -p "test_*.py"

test-scenarios:
	@$(PYTHON) -m tests.test_scenarios

lint:
	@$(PYTHON) manage.py lint

format:
	@$(PYTHON) manage.py format

check: lint test

clean:
	@$(PYTHON) manage.py clean
