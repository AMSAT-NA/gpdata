from spacetrack import SpaceTrackClient
import mysql.connector
import json
import os
import sys

"""Fetches new orbital elements from Space-Track for every satellite in
the satellites table that has an object number, updates its row, and
appends the elements to its history table (sat_<objnum>) in the history
database. Runs twice a day (docker/crontab).

Settings come from the environment: MYSQL_HOST, MYSQL_USER,
MYSQL_PASSWORD, MYSQL_DATABASE and MYSQL_HISTORY_DATABASE for the
databases (one login for both), SPACETRACK_USERNAME and
SPACETRACK_PASSWORD for Space-Track. On newark192 these were
tle_settings.conf, a second login typed into this file, and stauth.py.
"""

def setting(name, default=None):
    value = os.environ.get(name) or default
    if not value:
        sys.exit(f"gpupdate: {name} is not set")
    return value

host = setting("MYSQL_HOST", "db")
user = setting("MYSQL_USER")
password = setting("MYSQL_PASSWORD")
database = setting("MYSQL_DATABASE", "gpdata")
database2 = setting("MYSQL_HISTORY_DATABASE", "sat_tle")


def auth():
    return setting("SPACETRACK_USERNAME"), setting("SPACETRACK_PASSWORD")


satellite_name = "AMSAT_NAME"
satellite_id = "objnum"


def get_data(cursor, satellite_name, satellite_id):

    sql = f"""
        SELECT {satellite_name}, {satellite_id}
        FROM satellites
        WHERE {satellite_id} IS NOT NULL
    """

    cursor.execute(sql)
    rows = cursor.fetchall()

    return {row[0]: row[1] for row in rows}


def update_satellite(cursor, objnum, tle_block,
                     object_name, object_id, epoch,
                     meanmotion, mean_motion_dot, eccentricity,
                     inclination, raan, arg_peri,
                     meananomaly, norad,
                     rev_at_epoch, bstar, mmddot,
                     period, apoapsis, periapsis,
                     country, site, decay_date,
                     file_num, gp_id,
                     ephemeris_type,
                     classification_type,
                     element_set_no):

    sql = """

        UPDATE satellites

        SET

            tle = %s,
            OBJECT_NAME = %s,
            OBJECT_ID = %s,
            EPOCH = %s,

            MEAN_MOTION = %s,
            MEAN_MOTION_DOT = %s,
            ECCENTRICITY = %s,

            INCLINATION = %s,
            RA_OF_ASC_NODE = %s,
            ARG_OF_PERICENTER = %s,
            MEAN_ANOMALY = %s,

            NORAD_CAT_ID = %s,
            REV_AT_EPOCH = %s,

            BSTAR = %s,
            MEAN_MOTION_DDOT = %s,

            PERIOD = %s,
            APOAPSIS = %s,
            PERIAPSIS = %s,

            COUNTRY_CODE = %s,
            SITE = %s,
            DECAY_DATE = %s,

            FILE = %s,
            GP_ID = %s,

            EPHEMERIS_TYPE = %s,
            CLASSIFICATION_TYPE = %s,
            ELEMENT_SET_NO = %s,

            date = NOW()

        WHERE objnum = %s

    """

    cursor.execute(sql, (

        tle_block,
        object_name,
        object_id,
        epoch,

        meanmotion,
        mean_motion_dot,
        eccentricity,

        inclination,
        raan,
        arg_peri,
        meananomaly,

        norad,
        rev_at_epoch,

        bstar,
        mmddot,

        period,
        apoapsis,
        periapsis,

        country,
        site,
        decay_date,

        file_num,
        gp_id,

        ephemeris_type,
        classification_type,
        element_set_no,

        objnum

    ))


def ensure_sat_table(cursor2, objnum):

    table_name = f"sat_{objnum}"

    sql = f"""

        CREATE TABLE IF NOT EXISTS `{table_name}` (

            id INT AUTO_INCREMENT PRIMARY KEY,
            timestamp DATETIME NOT NULL,
            tle TEXT NOT NULL,

            OBJECT_NAME VARCHAR(255),
            OBJECT_ID VARCHAR(255),
            EPOCH DATETIME,

            MEAN_MOTION DOUBLE,
            MEAN_MOTION_DOT DOUBLE,
            ECCENTRICITY DOUBLE,

            INCLINATION DOUBLE,
            RA_OF_ASC_NODE DOUBLE,
            ARG_OF_PERICENTER DOUBLE,
            MEAN_ANOMALY DOUBLE,

            NORAD_CAT_ID BIGINT,
            REV_AT_EPOCH DOUBLE,

            BSTAR DOUBLE,
            MEAN_MOTION_DDOT DOUBLE,

            PERIOD DOUBLE,
            APOAPSIS DOUBLE,
            PERIAPSIS DOUBLE,

            COUNTRY_CODE VARCHAR(10),
            SITE VARCHAR(50),
            DECAY_DATE DATETIME,

            FILE INT UNSIGNED,
            GP_ID BIGINT,

            EPHEMERIS_TYPE INT,
            CLASSIFICATION_TYPE VARCHAR(10),
            ELEMENT_SET_NO INT

        )

    """

    cursor2.execute(sql)

    return table_name


def insert_sat_history(cursor2, table_name, tle_block,
                       object_name, object_id, epoch,
                       meanmotion, mean_motion_dot, eccentricity,
                       inclination, raan, arg_peri,
                       meananomaly, norad,
                       rev_at_epoch, bstar, mmddot,
                       period, apoapsis, periapsis,
                       country, site, decay_date,
                       file_num, gp_id,
                       ephemeris_type,
                       classification_type,
                       element_set_no):

    sql = f"""

        INSERT INTO `{table_name}` (

            timestamp,
            tle,

            OBJECT_NAME,
            OBJECT_ID,
            EPOCH,

            MEAN_MOTION,
            MEAN_MOTION_DOT,
            ECCENTRICITY,

            INCLINATION,
            RA_OF_ASC_NODE,
            ARG_OF_PERICENTER,
            MEAN_ANOMALY,

            NORAD_CAT_ID,
            REV_AT_EPOCH,

            BSTAR,
            MEAN_MOTION_DDOT,

            PERIOD,
            APOAPSIS,
            PERIAPSIS,

            COUNTRY_CODE,
            SITE,
            DECAY_DATE,

            FILE,
            GP_ID,

            EPHEMERIS_TYPE,
            CLASSIFICATION_TYPE,
            ELEMENT_SET_NO

        )

        VALUES (

            NOW(),

            %s,
            %s,
            %s,
            %s,

            %s,
            %s,
            %s,

            %s,
            %s,
            %s,
            %s,

            %s,
            %s,

            %s,
            %s,

            %s,
            %s,
            %s,

            %s,
            %s,
            %s,

            %s,
            %s,

            %s,
            %s,
            %s

        )

    """

    cursor2.execute(sql, (

        tle_block,
        object_name,
        object_id,
        epoch,

        meanmotion,
        mean_motion_dot,
        eccentricity,

        inclination,
        raan,
        arg_peri,
        meananomaly,

        norad,
        rev_at_epoch,

        bstar,
        mmddot,

        period,
        apoapsis,
        periapsis,

        country,
        site,
        decay_date,

        file_num,
        gp_id,

        ephemeris_type,
        classification_type,
        element_set_no

    ))


conn = mysql.connector.connect(
    host=host,
    user=user,
    password=password,
    database=database
)

cursor = conn.cursor()

objects = get_data(cursor, satellite_name, satellite_id)
obnums = list(objects.values())

if not obnums:
    print("No satellites found in database. Exiting.")
    exit()

st_username, st_password = auth()
st = SpaceTrackClient(st_username, st_password)

tles = st.gp(
    norad_cat_id=obnums,
    format="json",
    orderby="norad_cat_id",
    decay_date="null-val",
    creation_date=">now-1"
)

tles = json.loads(tles)

conn2 = mysql.connector.connect(
    host=host,
    user=user,
    password=password,
    database=database2
)

cursor2 = conn2.cursor()

print(f"gpupdate: {len(tles)} new element sets from Space-Track")

for sat in tles:

    line0 = sat.get("TLE_LINE0", f"0 {sat.get('OBJECT_NAME', '')}")
    line1 = sat["TLE_LINE1"]
    line2 = sat["TLE_LINE2"]

    objnum = int(sat["NORAD_CAT_ID"])
    tle_block = f"{line0}\n{line1}\n{line2}"

    object_name = sat.get("OBJECT_NAME")
    object_id = sat.get("OBJECT_ID")
    epoch = sat.get("EPOCH")

    meanmotion = sat.get("MEAN_MOTION")
    mean_motion_dot = sat.get("MEAN_MOTION_DOT")
    eccentricity = sat.get("ECCENTRICITY")

    inclination = sat.get("INCLINATION")
    raan = sat.get("RA_OF_ASC_NODE")
    arg_peri = sat.get("ARG_OF_PERICENTER")
    meananomaly = sat.get("MEAN_ANOMALY")

    norad = sat.get("NORAD_CAT_ID")
    rev_at_epoch = sat.get("REV_AT_EPOCH")

    bstar = sat.get("BSTAR")
    mmddot = sat.get("MEAN_MOTION_DDOT")

    period = sat.get("PERIOD")
    apoapsis = sat.get("APOAPSIS")
    periapsis = sat.get("PERIAPSIS")

    country = sat.get("COUNTRY_CODE")
    site = sat.get("SITE")
    decay_date = sat.get("DECAY_DATE")

    file_num = sat.get("FILE")
    gp_id = sat.get("GP_ID")

    ephemeris_type = sat.get("EPHEMERIS_TYPE")
    classification_type = sat.get("CLASSIFICATION_TYPE")
    element_set_no = sat.get("ELEMENT_SET_NO")

    update_satellite(
        cursor, objnum, tle_block,
        object_name, object_id, epoch,
        meanmotion, mean_motion_dot, eccentricity,
        inclination, raan, arg_peri,
        meananomaly, norad,
        rev_at_epoch, bstar, mmddot,
        period, apoapsis, periapsis,
        country, site, decay_date,
        file_num, gp_id,
        ephemeris_type,
        classification_type,
        element_set_no
    )

    table_name = ensure_sat_table(cursor2, objnum)

    insert_sat_history(
        cursor2, table_name, tle_block,
        object_name, object_id, epoch,
        meanmotion, mean_motion_dot, eccentricity,
        inclination, raan, arg_peri,
        meananomaly, norad,
        rev_at_epoch, bstar, mmddot,
        period, apoapsis, periapsis,
        country, site, decay_date,
        file_num, gp_id,
        ephemeris_type,
        classification_type,
        element_set_no
    )

conn.commit()
conn2.commit()

cursor.close()
conn.close()

cursor2.close()
conn2.close()
