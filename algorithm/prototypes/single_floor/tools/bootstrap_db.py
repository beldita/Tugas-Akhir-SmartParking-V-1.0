from engine.parking_state import ensure_database, reset_database, validate_graph


def bootstrap(reset=False):
    ensure_database()
    if reset:
        reset_database()
    errors = validate_graph()
    if errors:
        raise SystemExit("Graph validation failed:\n- " + "\n- ".join(errors))
    print("Database bootstrap selesai. Graph valid.")


if __name__ == "__main__":
    bootstrap()
