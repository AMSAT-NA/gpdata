#!/usr/bin/awk -f
# Prints the element sets of a TLE bulletin in the "NASA bare" layout of
# www.amsat.org's nasabare.txt / dailytle.txt: each name line followed by
# its line 1 and line 2, nothing else. Names lose trailing blanks; a "+"
# in line 1 (an exponent sign) becomes a space, as in the old files. The
# checksum is unchanged by that, since "+" and space both count 0.
{ sub(/\r$/, ""); line[NR] = $0 }
END {
    for (i = 1; i + 2 <= NR; i++) {
        if (line[i + 1] ~ /^1 / && line[i + 2] ~ /^2 / && line[i] !~ /^[12] /) {
            name = line[i]; sub(/[ \t]+$/, "", name)
            l1 = line[i + 1]; gsub(/\+/, " ", l1)
            print name; print l1; print line[i + 2]
            i += 2
        }
    }
}
