#!/usr/bin/env python3
"""
把代码包更新到腾讯云 SCF Web 函数，并等待函数回到 Active。

由 .github/workflows/deploy.yml 调用：
    python .github/scripts/deploy_scf.py dist.zip

环境变量：
    TENCENTCLOUD_SECRET_ID / TENCENTCLOUD_SECRET_KEY  CAM 子账号密钥（GitHub Secrets）
    SCF_REGION     例如 ap-beijing
    SCF_FUNCTION   函数名，例如 money
    SCF_NAMESPACE  默认 default

只调用 UpdateFunctionCode 和 GetFunction，不改环境变量、内存、超时等配置。
"""
from __future__ import annotations

import base64
import json
import os
import sys
import time

from tencentcloud.common import credential
from tencentcloud.common.exception.tencent_cloud_sdk_exception import TencentCloudSDKException
from tencentcloud.scf.v20180416 import models, scf_client


def main() -> int:
    if len(sys.argv) != 2:
        print("usage: deploy_scf.py <zip>", file=sys.stderr)
        return 2
    zip_path = sys.argv[1]
    region = os.environ["SCF_REGION"]
    name = os.environ["SCF_FUNCTION"]
    namespace = os.environ.get("SCF_NAMESPACE") or "default"

    with open(zip_path, "rb") as f:
        raw = f.read()
    print(f"[deploy] {zip_path}: {len(raw)} bytes -> {region}/{namespace}/{name}")

    cred = credential.Credential(os.environ["TENCENTCLOUD_SECRET_ID"], os.environ["TENCENTCLOUD_SECRET_KEY"])
    client = scf_client.ScfClient(cred, region)

    def get_status() -> tuple[str, str]:
        req = models.GetFunctionRequest()
        req.from_json_string(json.dumps({"FunctionName": name, "Namespace": namespace}))
        resp = client.GetFunction(req)
        return resp.Status or "", resp.StatusDesc or ""

    # 上一次更新还没结束时，平台会拒绝新的更新，先等一下
    for _ in range(30):
        status, _desc = get_status()
        if status not in ("Updating", "Creating", "Publishing"):
            break
        time.sleep(5)

    req = models.UpdateFunctionCodeRequest()
    req.from_json_string(json.dumps({
        "FunctionName": name,
        "Namespace": namespace,
        "ZipFile": base64.b64encode(raw).decode("ascii"),
    }))
    try:
        resp = client.UpdateFunctionCode(req)
    except TencentCloudSDKException as e:
        print(f"[deploy] UpdateFunctionCode failed: {e}", file=sys.stderr)
        return 1
    print(f"[deploy] UpdateFunctionCode ok, RequestId={resp.RequestId}")

    deadline = time.time() + 300
    while time.time() < deadline:
        status, desc = get_status()
        print(f"[deploy] status={status} {desc}")
        if status == "Active":
            print("[deploy] done")
            return 0
        if status.endswith("Failed"):
            print(f"[deploy] function update failed: {status} {desc}", file=sys.stderr)
            return 1
        time.sleep(5)
    print("[deploy] timeout waiting for Active", file=sys.stderr)
    return 1


if __name__ == "__main__":
    sys.exit(main())
