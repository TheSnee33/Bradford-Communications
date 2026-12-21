#!/usr/bin/env python3
"""Prints the one-tap Approve link for a course update.

Usage: course-approve-link.py <secret-file> <commit-sha> <file>[,<file>...]
The secret file holds the same key as ~/.course-approve-secret on BlueHost.
"""
import hashlib, hmac, sys, urllib.parse

secret = open(sys.argv[1]).read().strip().encode()
sha, files = sys.argv[2], sys.argv[3]
sig = hmac.new(secret, f"{sha}|{files}".encode(), hashlib.sha256).hexdigest()
query = urllib.parse.urlencode({"sha": sha, "files": files, "sig": sig})
print(f"https://www.bradfordcomm.com/course-approve-d73eb42ddb.php?{query}")
