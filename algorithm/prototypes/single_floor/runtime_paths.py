import os
from pathlib import Path


PROTOTYPE_DIR = Path(__file__).resolve().parent
ALGORITHM_DIR = PROTOTYPE_DIR.parents[1]
RUNTIME_DIR = (
    PROTOTYPE_DIR / Path(
        os.environ.get("SMART_PARKING_RUNTIME_DIR") or ALGORITHM_DIR / "runtime" / "single_floor"
    ).expanduser()
).resolve()
