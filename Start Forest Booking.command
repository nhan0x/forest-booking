#!/bin/zsh
cd "${0:A:h}"
/usr/bin/python3 scripts/dev.py
open http://127.0.0.1:8000/admin
