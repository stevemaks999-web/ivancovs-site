#!/usr/bin/env python3
"""Deploy a folder to cPanel hosting over the cPanel API (no SSH/FTP needed).

Usage:  python3 deploy/deploy.py staging|production [--dry-run]

Credentials come from env vars (GitHub Secrets in CI, a local .env for direct runs):
  CPANEL_HOST   e.g. server hostname (no scheme)
  CPANEL_USER   cPanel username
  CPANEL_TOKEN  cPanel API token
"""
import json, os, posixpath, sys, time, uuid, zipfile, tempfile
import urllib.request, urllib.parse
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent


def load_env():
    env_file = ROOT / ".env"
    if env_file.exists():
        for line in env_file.read_text().splitlines():
            line = line.strip()
            if line and not line.startswith("#") and "=" in line:
                k, v = line.split("=", 1)
                os.environ.setdefault(k.strip(), v.strip().strip('"').strip("'"))


def build_zip(source: Path, dest: Path, prefix: str = "") -> int:
    n = 0
    with zipfile.ZipFile(dest, "w", zipfile.ZIP_DEFLATED) as z:
        for p in sorted(source.rglob("*")):
            if p.is_file() and p.name != ".gitkeep" and ".git" not in p.parts:
                z.write(p, prefix + p.relative_to(source).as_posix())
                n += 1
    return n


class Cpanel:
    def __init__(self, host, user, token):
        self.base = f"https://{host}:2083"
        self.user = user
        self.auth = f"cpanel {user}:{token}"

    def _open(self, req):
        req.add_header("Authorization", self.auth)
        with urllib.request.urlopen(req, timeout=300) as r:
            return json.load(r)

    def upload(self, local: Path, remote_dir: str):
        boundary = uuid.uuid4().hex
        body = b""
        for name, val in (("dir", remote_dir), ("overwrite", "1")):
            body += (f"--{boundary}\r\nContent-Disposition: form-data; name=\"{name}\"\r\n\r\n{val}\r\n").encode()
        body += (f"--{boundary}\r\nContent-Disposition: form-data; name=\"file-1\"; "
                 f"filename=\"{local.name}\"\r\nContent-Type: application/zip\r\n\r\n").encode()
        body += local.read_bytes() + f"\r\n--{boundary}--\r\n".encode()
        req = urllib.request.Request(f"{self.base}/execute/Fileman/upload_files", data=body)
        req.add_header("Content-Type", f"multipart/form-data; boundary={boundary}")
        res = self._open(req)
        if res.get("status") != 1:
            sys.exit(f"upload failed: {res.get('errors')}")

    def deploy_zip(self, local: Path, remote_dir: str):
        remote_zip = f"{remote_dir}/{local.name}"
        self.upload(local, remote_dir)
        self.fileop("extract", remote_zip, remote_dir)
        self.fileop("unlink", remote_zip)

    def has_files(self, remote_dir: str) -> bool:
        q = urllib.parse.urlencode({"dir": remote_dir})
        res = self._open(urllib.request.Request(f"{self.base}/execute/Fileman/list_files?{q}"))
        return res.get("status") == 1 and bool(res.get("data"))

    def fileop(self, op, source, dest=None):
        q = {"cpanel_jsonapi_user": self.user, "cpanel_jsonapi_apiversion": "2",
             "cpanel_jsonapi_module": "Fileman", "cpanel_jsonapi_func": "fileop",
             "op": op, "sourcefiles": source}
        if dest:
            q["destfiles"] = dest
        res = self._open(urllib.request.Request(f"{self.base}/json-api/cpanel?" + urllib.parse.urlencode(q)))
        data = (res.get("cpanelresult", {}).get("data") or [{}])[0]
        if res.get("cpanelresult", {}).get("error") or data.get("result") != 1:
            sys.exit(f"fileop {op} failed: {data.get('reason') or res}")


def main():
    args = [a for a in sys.argv[1:] if not a.startswith("--")]
    dry = "--dry-run" in sys.argv
    if len(args) != 1:
        sys.exit(__doc__)
    cfg = json.loads((ROOT / "deploy/targets.json").read_text()).get(args[0])
    if not cfg:
        sys.exit(f"unknown target {args[0]}")
    stamp = time.strftime("%Y%m%d-%H%M%S")
    source = ROOT / cfg["source"]
    zpath = Path(tempfile.gettempdir()) / f"deploy-{stamp}.zip"
    count = build_zip(source, zpath)
    extra = cfg.get("files", [])
    print(f"target={args[0]} ({cfg['domain']}) files={count} extra_files={len(extra)} zip={zpath.stat().st_size}B")
    if count == 0 and not extra:
        print("nothing to deploy"); return
    dirs = cfg.get("dirs", [])
    for item in dirs:
        if not (ROOT / item["from"]).is_dir():
            sys.exit(f"extra dir not found: {item['from']}")
        print(f"dir: {item['from']} -> {item['to']}")
    if dry:
        print("dry-run: not uploading"); return
    load_env()
    try:
        c = Cpanel(os.environ["CPANEL_HOST"], os.environ["CPANEL_USER"], os.environ["CPANEL_TOKEN"])
    except KeyError as e:
        sys.exit(f"missing env var {e}")
    if count:
        c.deploy_zip(zpath, cfg["docroot"])
    zpath.unlink(missing_ok=True)
    # Отдельные папки вне source: {"from": "папка в репозитории", "to": "куда положить её целиком, относительно docroot"}
    for i, item in enumerate(dirs):
        src = ROOT / item["from"]
        z = Path(tempfile.gettempdir()) / f"deploy-{stamp}-dir{i}.zip"
        n = build_zip(src, z, src.name + "/")
        c.deploy_zip(z, posixpath.normpath(posixpath.join(cfg["docroot"], item["to"])))
        z.unlink(missing_ok=True)
        print(f"dir: {src.name} ({n} files) done")
    # Большие файлы не лежат в git (PDF-каталоги): копируем папку на самом сервере, если её там ещё нет.
    for item in cfg.get("server_copies", []):
        dest = posixpath.normpath(posixpath.join(cfg["docroot"], item["to"]))
        target = f"{dest}/{posixpath.basename(item['from'])}"
        if c.has_files(target):
            print(f"server copy: {posixpath.basename(target)} already there"); continue
        c.fileop("copy", item["from"], dest)
        if not c.has_files(target):
            sys.exit(f"server copy failed: {posixpath.basename(target)}")
        print(f"server copy: {posixpath.basename(target)} done")
    # Отдельные файлы вне папки source: {"from": "путь в репозитории", "to": "папка относительно docroot"}
    for i, item in enumerate(extra):
        src = ROOT / item["from"]
        if not src.is_file():
            sys.exit(f"extra file not found: {item['from']}")
        remote_dir = posixpath.normpath(posixpath.join(cfg["docroot"], item["to"]))
        z = Path(tempfile.gettempdir()) / f"deploy-{stamp}-extra{i}.zip"
        with zipfile.ZipFile(z, "w", zipfile.ZIP_DEFLATED) as zf:
            zf.write(src, src.name)
        c.deploy_zip(z, remote_dir)
        z.unlink(missing_ok=True)
        print(f"extra: {src.name} -> {item['to']}")
    if args[0] == "production" and os.environ.get("CF_API_TOKEN") and os.environ.get("CF_ZONE_ID"):
        try:
            req = urllib.request.Request(
                f"https://api.cloudflare.com/client/v4/zones/{os.environ['CF_ZONE_ID']}/purge_cache",
                data=json.dumps({"purge_everything": True}).encode(),
                method="POST",
                headers={"Authorization": f"Bearer {os.environ['CF_API_TOKEN']}", "Content-Type": "application/json"},
            )
            with urllib.request.urlopen(req, timeout=20) as r:
                print(f"cloudflare purge: {r.status}")
        except Exception as e:  # noqa: BLE001
            print(f"cloudflare purge skipped: {e}")
    print("deployed OK")


if __name__ == "__main__":
    main()
