import mysql.connector
import datetime
from datetime import date
import os
import configparser
import argparse
import json
from xml.sax.saxutils import escape

# Database settings come from the environment (MYSQL_HOST, MYSQL_USER,
# MYSQL_PASSWORD, MYSQL_DATABASE), as in the web container. A
# tle_settings.conf next to this script, as on newark192, still works
# when the environment doesn't set them.
script_dir = os.path.dirname(os.path.abspath(__file__))
config_path = os.path.join(script_dir, "tle_settings.conf")

config = configparser.ConfigParser()
config.read(config_path)
sql = config["sql"] if config.has_section("sql") else {}

host = os.environ.get("MYSQL_HOST") or sql.get("host", "db")
user = os.environ.get("MYSQL_USER") or sql.get("user")
password = os.environ.get("MYSQL_PASSWORD") or sql.get("password")
database = os.environ.get("MYSQL_DATABASE") or sql.get("database", "gpdata")

parser = argparse.ArgumentParser()
parser.add_argument("--format", choices=["tle", "json", "kvn", "xml"], default="tle")
args = parser.parse_args()

conn = mysql.connector.connect(host=host, user=user, password=password, database=database)
cursor = conn.cursor(dictionary=True)

if args.format == "tle":
    query = """SELECT tle, AMSAT_NAME, OBJECT_NAME, OBJECT_ID, INCLINATION, ECCENTRICITY, RA_OF_ASC_NODE, ARG_OF_PERICENTER, MEAN_ANOMALY, MEAN_MOTION, PERIOD, APOAPSIS, PERIAPSIS, COUNTRY_CODE, EPOCH, NORAD_CAT_ID, REV_AT_EPOCH, BSTAR, EPHEMERIS_TYPE, CLASSIFICATION_TYPE, ELEMENT_SET_NO, MEAN_MOTION_DDOT, MEAN_MOTION_DOT FROM satellites WHERE tle IS NOT NULL AND status = 'Active'"""
else:
    query = """SELECT AMSAT_NAME, OBJECT_NAME, OBJECT_ID, INCLINATION, ECCENTRICITY, RA_OF_ASC_NODE, ARG_OF_PERICENTER, MEAN_ANOMALY, MEAN_MOTION, PERIOD, APOAPSIS, PERIAPSIS, COUNTRY_CODE, EPOCH, NORAD_CAT_ID, REV_AT_EPOCH, BSTAR, EPHEMERIS_TYPE, CLASSIFICATION_TYPE, ELEMENT_SET_NO, MEAN_MOTION_DDOT, MEAN_MOTION_DOT FROM satellites WHERE tle IS NOT NULL AND status = 'Active'"""

cursor.execute(query)
rows = cursor.fetchall()

if not rows:
    print("No satellites with TLEs found in database. Exiting.")
    exit()
if args.format == "json":
    print(json.dumps(rows, indent=4, default=str))
elif args.format == "kvn":
    for row in rows:
        print(f"CCSDS_OMM_VERS       = 2.0")
        print(f"CREATION_DATE        = ")
        print(f"ORIGINATOR           = \n")
        print(f"AMSAT_NAME           = {row['AMSAT_NAME']}")
        print(f"OBJECT_NAME          = {row['OBJECT_NAME']}")
        print(f"OBJECT_ID            = {row['OBJECT_ID']}")
        print(f"EPOCH                = {row['EPOCH']}")
        print(f"MEAN_MOTION          = {row['MEAN_MOTION']}")
        print(f"ECCENTRICITY         = {row['ECCENTRICITY']}")
        print(f"INCLINATION          = {row['INCLINATION']}")
        print(f"RA_OF_ASC_NODE       = {row['RA_OF_ASC_NODE']}")
        print(f"ARG_OF_PERICENTER    = {row['ARG_OF_PERICENTER']}")
        print(f"MEAN_ANOMALY         = {row['MEAN_ANOMALY']}\n")
        print(f"NORAD_CAT_ID         = {row['NORAD_CAT_ID']}")
        print(f"REV_AT_EPOCH         = {row['REV_AT_EPOCH']}")
        print(f"BSTAR                = {row['BSTAR']}")
        print(f"EPHEMERIS_TYPE       = {row['EPHEMERIS_TYPE']}")
        print(f"CLASSIFICATION_TYPE  = {row['CLASSIFICATION_TYPE']}")
        print(f"ELEMENT_SET_NO       = {row['ELEMENT_SET_NO']}")
        print(f"MEAN_MOTION_DDOT     = {row['MEAN_MOTION_DDOT']}")
        print(f"MEAN_MOTION_DOT      = {row['MEAN_MOTION_DOT']}\n")
elif args.format == "xml":
    # SatPC32 reads this file line by line rather than parsing it, so two
    # things are required: the XML declaration on the first line, and each
    # satellite's data on a single line with no indentation. The rest of the
    # layout follows the CCSDS OMM standard and CelesTrak's output.
    # See bulletin-xml-changes.md for the tests behind this.

    # A satellite needs every one of these to be usable. Rows missing any are
    # skipped, instead of being written out with "None" in each field.
    required_fields = [
        "OBJECT_NAME", "OBJECT_ID", "EPOCH", "MEAN_MOTION", "ECCENTRICITY",
        "INCLINATION", "RA_OF_ASC_NODE", "ARG_OF_PERICENTER", "MEAN_ANOMALY",
        "NORAD_CAT_ID", "BSTAR", "MEAN_MOTION_DOT", "MEAN_MOTION_DDOT",
    ]

    def tag(name, value):
        """One XML element on a single line, with & < > escaped."""
        return f"<{name}>{escape(str(value))}</{name}>"

    creation_date = datetime.datetime.now().replace(microsecond=0).isoformat() + "Z"

    print('<?xml version="1.0" encoding="UTF-8"?>')
    print('<ndm xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" '
          'xsi:noNamespaceSchemaLocation="https://sanaregistry.org/r/'
          'ndmxml_unqualified/ndmxml-2.0.0-master-2.0.xsd">')

    for row in rows:
        if any(row[field] is None or row[field] == "" for field in required_fields):
            continue

        metadata = (
            tag("AMSAT_NAME", row["AMSAT_NAME"])
            + tag("OBJECT_NAME", row["OBJECT_NAME"])
            + tag("OBJECT_ID", row["OBJECT_ID"])
            # Required by the standard and the same for every AMSAT satellite.
            + tag("CENTER_NAME", "EARTH")
            + tag("REF_FRAME", "TEME")
            + tag("TIME_SYSTEM", "UTC")
            + tag("MEAN_ELEMENT_THEORY", "SGP4")
        )
        mean_elements = "".join(tag(f, row[f]) for f in (
            "EPOCH", "MEAN_MOTION", "ECCENTRICITY", "INCLINATION",
            "RA_OF_ASC_NODE", "ARG_OF_PERICENTER", "MEAN_ANOMALY",
        ))
        tle_parameters = "".join(tag(f, row[f]) for f in (
            "EPHEMERIS_TYPE", "CLASSIFICATION_TYPE", "NORAD_CAT_ID",
            "ELEMENT_SET_NO", "REV_AT_EPOCH", "BSTAR", "MEAN_MOTION_DOT",
            "MEAN_MOTION_DDOT",
        ))

        print('<omm id="CCSDS_OMM_VERS" version="2.0">')
        print(
            f"<header>{tag('CREATION_DATE', creation_date)}"
            f"{tag('ORIGINATOR', 'AMSAT')}</header>"
            f"<body><segment>"
            f"<metadata>{metadata}</metadata>"
            f"<data><meanElements>{mean_elements}</meanElements>"
            f"<tleParameters>{tle_parameters}</tleParameters></data>"
            f"</segment></body></omm>"
        )

    print("</ndm>")

else:
    print(f'''SB KEPS @ AMSAT  $ORB{date.today().strftime('%y%j')}.1
2Line Orbital Elements {date.today().strftime('%y%j')}.AMSAT

QST de KW1CDR

AMSAT Orbital Elements for Amateur Satellites in TLE Format
From Orbital Analysis Office
New England Sci-Tech STEM Education Center
West Townsend, MA {date.today().strftime('%B %d, %Y')}
To all radio amateurs

These element sets describe the orbits of various satellites
in use by the amateur radio community. For details see:
www.amsat.org/keplerian-elements-formats/

A daily update of element sets is available at:
www.amsat.org/tle/daily-bulletin.txt
or without bulletin text:
www.amsat.org/tle/dailytle.txt\n''')

    for row in rows:
        tle_block = row['tle']
        name = row['AMSAT_NAME']
        tle_lines = tle_block.splitlines()
        
        if len(tle_lines) >= 3:
            line0 = name
            line1 = tle_lines[1].strip()
            line2 = tle_lines[2].strip()
        elif len(tle_lines) == 2:
            line0 = name
            line1 = tle_lines[0].strip()
            line2 = tle_lines[1].strip()
        else:
            line0 = name
            line1 = tle_block.strip()
            line2 = ""

        print(f"{line0}\n{line1}\n{line2}")

cursor.close()
conn.close()
