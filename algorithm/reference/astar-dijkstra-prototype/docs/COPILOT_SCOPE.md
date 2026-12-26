# Operator Copilot Scope

The copilot answers questions about current capacity, stale sensors, historical
obstacles, reroutes, and topology revisions. It retrieves only curated `docs/`
content and read-only application queries.

It must disclose unavailable or stale source data. It must not change parking
status, reserve slots, publish MQTT messages, or control gates. Escalate any
operational action to an authenticated operator.
