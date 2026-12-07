#!/usr/bin/env python3
"""把 web/ 打成可直接部署到服务器的干净 zip。

只打运行必需文件，明确排除：
  - storage/ 下所有运行时产物（数据库、install.lock、oauth.key、备份、缓存、日志、同步状态）
  - .env（含本机配置与可能的凭证）
  - node_modules / runtime / package.json 等构建与运行期产物（app.css 已编译好）
  - test_* 测试脚本、临时文件

zip 内不带顶层目录，解压直接铺进部署目录（nginx root 指向 <部署目录>/public）。

用法：
    python tools/pack_web.py                        # 输出到桌面
    python tools/pack_web.py --out /tmp/x.zip
"""
from __future__ import annotations

import argparse
import os
import zipfile
from datetime import datetime
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
WEB = ROOT / "web"

SKIP_DIRS = {"node_modules", "runtime", "__pycache__", ".git"}
SKIP_FILES = {
    "package.json", "package-lock.json", "tailwind-src.css",
    "config.local.php", ".env", ".example.env",
}
SKIP_SUFFIX = {".sqlite", ".sqlite-wal", ".sqlite-shm", ".log", ".zip", ".tmp", ".bak", ".key"}

# storage 是运行时目录，整个跳过内容，包里只留空目录 + .gitkeep
KEEP_EMPTY_DIRS = {
    "storage": 0o775,
    "storage/backup": 0o775,
    "storage/cache": 0o775,
    "storage/logs": 0o775,
    "storage/pan": 0o775,
    "storage/tmp": 0o775,
    "data": 0o755,
}


def default_out() -> Path:
    desktop = Path(os.path.expanduser("~")) / "Desktop"
    if not desktop.is_dir():
        desktop = ROOT
    return desktop / f"pansou-web-{datetime.now():%Y%m%d}.zip"


def iter_files():
    for path in sorted(WEB.rglob("*")):
        rel = path.relative_to(WEB)
        parts = rel.parts
        if any(part in SKIP_DIRS for part in parts):
            continue
        if parts[0] == "storage":  # 运行时目录，单独处理
            continue
        if path.is_dir():
            continue
        if path.name in SKIP_FILES or path.suffix in SKIP_SUFFIX:
            continue
        if path.name.startswith("test_") and path.suffix in (".php", ".py"):
            continue
        if path.name.startswith(".") and path.name not in {".htaccess", ".gitkeep", ".env.example"}:
            continue
        yield path, rel


def to_zipinfo(name: str, mode: int, is_dir: bool = False) -> zipfile.ZipInfo:
    info = zipfile.ZipInfo(name, date_time=datetime.now().timetuple()[:6])
    info.external_attr = ((0o40000 if is_dir else 0o100000) | mode) << 16
    info.compress_type = zipfile.ZIP_DEFLATED
    return info


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--out", default="", help="输出 zip 路径，默认放桌面")
    args = ap.parse_args()

    out = Path(args.out) if args.out else default_out()
    out.parent.mkdir(parents=True, exist_ok=True)
    files = list(iter_files())
    if not files:
        print("web/ 下没有可打包的文件", flush=True)
        return 1

    with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
        written = set()
        for d, mode in KEEP_EMPTY_DIRS.items():
            zf.writestr(to_zipinfo(d + "/", mode, True), b"")
            written.add(d + "/")
        zf.writestr(to_zipinfo("storage/.gitkeep", 0o644),
                    b"# \xe8\xbf\x90\xe8\xa1\x8c\xe6\x97\xb6\xe6\x95\xb0\xe6\x8d\xae\xe5\xad\x98\xe8\xbf\x99\xe9\x87\x8c\n")
        for path, rel in files:
            name = rel.as_posix()
            mode = 0o755 if (name.startswith("bin/") and path.suffix == ".php") or name == "think" else 0o644
            zf.writestr(to_zipinfo(name, mode), path.read_bytes())

    size = out.stat().st_size
    print(f"已生成 {out}")
    print(f"  {len(files) + len(KEEP_EMPTY_DIRS) + 1} 个条目，{size / 1024:.0f} KB")
    print(f"  内容：{', '.join(sorted({p.parts[0] for _, p in files}))}")
    print("  已排除：storage 运行时数据、install.lock、oauth.key、.env、node_modules、runtime、测试脚本")
    print("  解压：mkdir -p <部署目录> && unzip -o -d <部署目录> " + out.name)
    print("  解压后记得 chmod（1Panel 面板解压不保留权限位）：")
    print("    find <部署目录> -type d -exec chmod 755 {} \\; && chmod 775 <部署目录>/storage")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
