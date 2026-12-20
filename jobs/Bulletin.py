import mysql.connector
import datetime
from datetime import date
import os
import configparser
import argparse
import json
import sys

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
    query = """SELECT tle, AMSAT_NAME, OBJECT_NAME, OBJECT_ID, INCLINATION, ECCENTRICITY, RA_OF_ASC_NODE, ARG_OF_PERICENTER, MEAN_ANOMALY, MEAN_MOTION, PERIOD, APOAPSIS, PERIAPSIS, COUNTRY_CODE, EPOCH, NORAD_CAT_ID, REV_AT_EPOCH, BSTAR, EPHEMERIS_TYPE, CLASSIFICATION_TYPE, ELEMENT_SET_NO, MEAN_MOTION_DDOT, MEAN_MOTION_DOT FROM satellites WHERE tle IS NOT NULL AND status = 'Active' AND LENGTH(OBJNUM) < 6 AND NORAD_CAT_ID <= 69999"""
else:
    query = """SELECT AMSAT_NAME, OBJECT_NAME, OBJECT_ID, INCLINATION, ECCENTRICITY, RA_OF_ASC_NODE, ARG_OF_PERICENTER, MEAN_ANOMALY, MEAN_MOTION, PERIOD, APOAPSIS, PERIAPSIS, COUNTRY_CODE, EPOCH, NORAD_CAT_ID, REV_AT_EPOCH, BSTAR, EPHEMERIS_TYPE, CLASSIFICATION_TYPE, ELEMENT_SET_NO, MEAN_MOTION_DDOT, MEAN_MOTION_DOT FROM satellites WHERE tle IS NOT NULL AND status = 'Active'"""

cursor.execute(query)
rows = cursor.fetchall()

# The OMM formats need the Space-Track elements. A satellite added by hand
# that Space-Track has never returned data for has none of them, so skip it
# instead of writing "null"/"None" in every field. Same rule as
# bulletinPC32.py. (The TLE format already needs NORAD_CAT_ID in its query.)
if args.format != "tle":
    required_fields = [
        "OBJECT_NAME", "OBJECT_ID", "EPOCH", "MEAN_MOTION", "ECCENTRICITY",
        "INCLINATION", "RA_OF_ASC_NODE", "ARG_OF_PERICENTER", "MEAN_ANOMALY",
        "NORAD_CAT_ID", "BSTAR", "MEAN_MOTION_DOT", "MEAN_MOTION_DDOT",
    ]
    usable = []
    for row in rows:
        if any(row[field] is None or row[field] == "" for field in required_fields):
            print(f"Bulletin.py: skipped {row['AMSAT_NAME']} ({args.format}): no Space-Track elements",
                  file=sys.stderr)
        else:
            usable.append(row)
    rows = usable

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
    print(f"""<omm id = "CCSDS_OMM_VERS" version="2.0">
    <body>
        <header>
            <CREATION_DATE>{datetime.datetime.now().replace(microsecond=0).isoformat() + "Z"}</CREATION_DATE>
            <ORIGINATOR>AMSAT</ORIGINATOR>
        </header>""")
    for row in rows:
        print(f"""        <segment>
            <metadata>
                <AMSAT_NAME>{row['AMSAT_NAME']}</AMSAT_NAME>
                <OBJECT_NAME>{row['OBJECT_NAME']}</OBJECT_NAME>
                <OBJECT_ID>{row['OBJECT_ID']}</OBJECT_ID>
            </metadata>
            <data>
                <meanElements>
                    <EPOCH>{row['EPOCH']}</EPOCH>
                    <MEAN_MOTION>{row['MEAN_MOTION']}</MEAN_MOTION>
                    <ECCENTRICITY>{row['ECCENTRICITY']}</ECCENTRICITY>
                    <INCLINATION>{row['INCLINATION']}</INCLINATION>
                    <RA_OF_ASC_NODE>{row['RA_OF_ASC_NODE']}</RA_OF_ASC_NODE>
                    <ARG_OF_PERICENTER>{row['ARG_OF_PERICENTER']}</ARG_OF_PERICENTER>
                    <MEAN_ANOMALY>{row['MEAN_ANOMALY']}</MEAN_ANOMALY>
                </meanElements>
                <tleParameters>
                    <NORAD_CAT_ID>{row['NORAD_CAT_ID']}</NORAD_CAT_ID>
                    <REV_AT_EPOCH>{row['REV_AT_EPOCH']}</REV_AT_EPOCH>
                    <BSTAR>{row['BSTAR']}</BSTAR>
                    <CLASSIFICATION_TYPE>{row['CLASSIFICATION_TYPE']}</CLASSIFICATION_TYPE>
                    <ELEMENT_SET_NO>{row['ELEMENT_SET_NO']}</ELEMENT_SET_NO>
                    <EPHEMERIS_TYPE>{row['EPHEMERIS_TYPE']}</EPHEMERIS_TYPE>
                    <MEAN_MOTION_DDOT>{row['MEAN_MOTION_DDOT']}</MEAN_MOTION_DDOT>
                    <MEAN_MOTION_DOT>{row['MEAN_MOTION_DOT']}</MEAN_MOTION_DOT>
                </tleParameters>
            </data>
        </segment>""")
    
    print("""   </body>
</omm>""")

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
