"""Writes tms/phpunit.shard.xml: tms/phpunit.xml with its test suites replaced
by the test files of one shard (usage: phpunit_shard.py <index 1..N> <N>).

Files are spread by size (largest first, onto the lightest shard) so the CI
jobs take about the same time; every test file of the suites lands in exactly
one shard, or the script fails.
"""

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2] / "tms"
SUITES = ["tests/Unit", "tests/Feature", "tests/Arch"]


def main() -> None:
    index, total = int(sys.argv[1]), int(sys.argv[2])
    if not 1 <= index <= total:
        sys.exit(f"shard {index}/{total} out of range")

    files = sorted(
        str(p.relative_to(ROOT))
        for suite in SUITES
        for p in (ROOT / suite).rglob("*Test.php")
    )
    if not files:
        sys.exit("no test file found")

    shards: list[list[str]] = [[] for _ in range(total)]
    weights = [0] * total
    for f in sorted(files, key=lambda f: (-(ROOT / f).stat().st_size, f)):
        lightest = weights.index(min(weights))
        shards[lightest].append(f)
        weights[lightest] += (ROOT / f).stat().st_size

    assigned = sorted(f for shard in shards for f in shard)
    if assigned != files:
        sys.exit("a test file is missing or assigned twice")

    mine = sorted(shards[index - 1])
    entries = "\n".join(f"            <file>{f}</file>" for f in mine)
    suite = f'    <testsuites>\n        <testsuite name="Shard{index}">\n{entries}\n        </testsuite>\n    </testsuites>'

    xml = (ROOT / "phpunit.xml").read_text()
    shard_xml, count = re.subn(r"    <testsuites>.*?</testsuites>", suite, xml, flags=re.S)
    if count != 1:
        sys.exit("phpunit.xml: <testsuites> not found")
    (ROOT / "phpunit.shard.xml").write_text(shard_xml)
    print(f"shard {index}/{total}: {len(mine)} of {len(files)} test files")


if __name__ == "__main__":
    main()
