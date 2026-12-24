"""Prints a Palm OS database of element sets, for amsat.pdb.

www.amsat.org has always published its TLE file in this form too, for
PocketSat on Palm handhelds. The layout is the old file's, byte for byte:
one record per line of nasabare.txt, newline included.

Usage: tle_pdb.py nasabare.txt > amsat.pdb
"""

import os
import struct
import sys
from datetime import datetime, timezone


def palm_database(lines, written):
    """lines: the TLE file's lines as bytes. written: Unix time."""
    name = datetime.fromtimestamp(written, timezone.utc).strftime("amsat %Y-%m-%d")
    # Name, attributes, version, created, modified, backed up, modification
    # number, app info, sort info, type, creator, unique ID seed, next
    # record list, number of records.
    header = struct.pack(
        ">32sHHIIIIII4s4sIIH", name.encode("ascii"), 0, 1, written, written,
        0, 0, 0, 0, b"iTLE", b"pSat", 0, 0, len(lines))
    offset = len(header) + 8 * len(lines)
    index = b""
    for line in lines:
        index += struct.pack(">II", offset, 0)
        offset += len(line)
    return header + index + b"".join(lines)


if __name__ == "__main__":
    with open(sys.argv[1], "rb") as f:
        lines = f.read().splitlines(keepends=True)
    if not lines:
        sys.exit("tle_pdb: no element sets")
    sys.stdout.buffer.write(palm_database(lines, int(os.path.getmtime(sys.argv[1]))))
