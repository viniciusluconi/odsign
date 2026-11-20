#!/usr/bin/python3
"""Envia o arquivo da VPS ao bucket de recuperação com a identidade autorizada do aplicativo."""
import json
import re
import subprocess
import sys
from pathlib import Path

import boto3
from boto3.s3.transfer import TransferConfig
from botocore.exceptions import ClientError

archive = Path(sys.argv[1])
if not re.fullmatch(r"odsign-\d{8}T\d{6}Z\.tar\.gz", archive.name):
    sys.exit("Nome de backup inesperado")
php = r"""
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$disk = config('filesystems.disks.s3');
if (empty($disk['key']) || empty($disk['secret'])) exit(1);
echo json_encode([$disk['key'], $disk['secret'], $disk['token'] ?? null], JSON_THROW_ON_ERROR);
"""
compose = ["docker", "compose", "-f", "docker-compose.yml", "-f", "docker-compose.override.yml"]
try:
    result = subprocess.run(compose + ["exec", "-T", "app", "php", "-r", php],
                            check=True, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
    key, secret, token = json.loads(result.stdout)
    session = boto3.Session(aws_access_key_id=key, aws_secret_access_key=secret,
                            aws_session_token=token, region_name="sa-east-1")
    owner = session.client("sts", endpoint_url="https://sts.sa-east-1.amazonaws.com").get_caller_identity()["Account"]
    s3 = session.client("s3", endpoint_url="https://s3.sa-east-1.amazonaws.com")
    target = "postgresql/" + archive.name.replace("odsign-", "odsign-vps-", 1)
    s3.upload_file(str(archive), "odsign-backup-db", target,
                   ExtraArgs={"ExpectedBucketOwner": owner, "ServerSideEncryption": "AES256", "ChecksumAlgorithm": "SHA256"},
                   Config=TransferConfig(use_threads=False))
    print("Backup enviado a s3://odsign-backup-db/" + target)
except ClientError as error:
    sys.exit("Envio S3: " + error.response["Error"]["Code"])
except Exception as error:
    # A exceção completa de um SDK ou processo pode incluir dados de autenticação.
    lookup = error.__context__
    if isinstance(lookup, ClientError):
        sys.exit("Envio S3: " + lookup.response["Error"]["Code"])
    sys.exit("Falha no envio S3: " + type(error).__name__)
