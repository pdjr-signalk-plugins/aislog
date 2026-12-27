# aislog
Create a WordPress ship's (b)log from AIS position reports.

**aislog** is a collection of scripts that collate, distribute and
present AIS position reports as a consolidated log of ship's data.

## aislog-uploader

**aislog-uploader** is small, stand-alone, server that listens on a
UDP port for incoming AIS position reports, discards duplicates, and
assembles a daily log which at the end of each day is emailed away for
archiving or further processing. A copy of each log can be cached
locally if desired.

Additional attachments can be added to the end-of-day upload: these
can be local files or the results of requests to local or remote
APIs. On my boat I call the local Signal K API and the VRM (Victron
Remote Management) API in order to retrieve various resource data which
is attached to the outgoing email alongside the AIS log.

## aislog-wordpress

**aislog-wordpress** is a collection of WordPress plugins that accept
a daily log of AIS position reports and other data and creates from
them a blog post that presents the accumulated data in a meaningful
way.

# Author

Paul Reeve <preeve_at_pdjr_dot_eu>
