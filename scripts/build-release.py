#!/usr/bin/env python3
# Aptnex Share Preview — scripts/build-release.py
# Author: Aptnex
# Author URI: https://aptnex.com/
# Copyright (C) 2026 Aptnex
# SPDX-License-Identifier: GPL-2.0-or-later
# License URI: https://www.gnu.org/licenses/gpl-2.0.html
# Package: Aptnex\SharePreview
"""Build an allowlisted, deterministic ZIP. Never traverse local WordPress or test data."""
import argparse,hashlib,json,re,zipfile,shutil
from pathlib import Path
root=Path(__file__).resolve().parents[1]
slug='aptnex-share-preview'
version=re.search(r'^ \* Version:\s*(\S+)',(root/(slug+'.php')).read_text(),re.M)[1]
parser=argparse.ArgumentParser(description=__doc__)
parser.add_argument('--output-dir', type=Path, default=root/'artifacts', help='Destination directory for ZIP, stage and manifest')
args=parser.parse_args()
files=[root/name for name in (slug+'.php','uninstall.php','readme.txt','LICENSE','CHANGELOG.md','README.md','scripts/build-release.py')]
for name in ('includes','assets','languages'):
 files.extend(p for p in (root/name).rglob('*') if p.is_file() and p.suffix in ('.php','.js','.css','.pot'))
assert all(p.exists() for p in files)
readme=(root/'readme.txt').read_text();assert 'Stable tag: '+version+'\n' in readme
out=args.output_dir.resolve();out.mkdir(parents=True,exist_ok=True)
stage=out/'stage'/slug
if stage.exists():shutil.rmtree(stage)
manifest=[]
archive=out/(slug+'-'+version+'.zip')
with zipfile.ZipFile(archive,'w',compression=zipfile.ZIP_DEFLATED,compresslevel=9) as z:
 for p in sorted(files):
  relative=p.relative_to(root)
  assert not p.is_symlink() and all(not part.startswith('.') for part in relative.parts)
  data=p.read_bytes();destination=stage/relative;destination.parent.mkdir(parents=True,exist_ok=True);destination.write_bytes(data)
  info=zipfile.ZipInfo(str(Path(slug)/relative),date_time=(2026,1,1,0,0,0));info.compress_type=zipfile.ZIP_DEFLATED;info.external_attr=0o100644<<16;z.writestr(info,data)
  manifest.append({'file':str(relative),'bytes':len(data),'sha256':hashlib.sha256(data).hexdigest()})
sha=hashlib.sha256(archive.read_bytes()).hexdigest()
(out/(archive.name+'.sha256')).write_text(sha+'  '+archive.name+'\n')
(out/'release-manifest.json').write_text(json.dumps({'version':version,'zip':archive.name,'sha256':sha,'files':manifest},indent=2)+'\n')
print(str(archive));print(str(len(files))+' allowlisted files; SHA256 '+sha)
