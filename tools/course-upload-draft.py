#!/usr/bin/env python3
"""Sends draft files from a commit to bradfordcomm.com, ready for Approve.

Usage: course-upload-draft.py <secret-file> <commit-sha> <file> [<file>...]
Nothing goes live until the Approve link for the same commit is used. This is
how updates reach the site while the GitHub repository is private.
Some BlueHost requests need a real browser; if this prints the page's cookie
script instead of "saved", run it from a signed-in browser tab instead.
"""
import hashlib, hmac, subprocess, sys, urllib.parse, urllib.request

secret = open(sys.argv[1]).read().strip().encode()
sha = sys.argv[2]
for name in sys.argv[3:]:
    body = subprocess.check_output(["git", "show", f"{sha}:{name}"])
    text = f"upload|{sha}|{name}|{hashlib.sha256(body).hexdigest()}"
    sig = hmac.new(secret, text.encode(), hashlib.sha256).hexdigest()
    query = urllib.parse.urlencode({"upload": 1, "sha": sha, "file": name, "sig": sig})
    req = urllib.request.Request(f"https://www.bradfordcomm.com/course-approve-d73eb42ddb.php?{query}", body, {"Content-Type": "application/octet-stream"})
    print(name, urllib.request.urlopen(req).read().decode()[:200])
