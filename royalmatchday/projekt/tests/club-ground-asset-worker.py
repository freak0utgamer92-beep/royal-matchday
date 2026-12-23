"""Execute the real local worker against exported database production plans."""
import argparse
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile

parser=argparse.ArgumentParser()
parser.add_argument("--plans",type=Path,required=True)
args=parser.parse_args()
project=Path(__file__).resolve().parents[1]
worker=project/"tools/ground-assets/worker.py"
plans=sorted(args.plans.glob("asset-plan-*.json"))
if len(plans)<4:
    raise RuntimeError("Die vier Produktionspläne aus dem PHP-Integrationstest fehlen")
with tempfile.TemporaryDirectory(prefix="ground-assets-test-") as temporary:
    for plan in plans:
        output=Path(temporary)/plan.stem
        command=[sys.executable,str(worker),"--input",str(plan),"--references",
                 str(project/"tools/ground-assets/references"),"--output",str(output),
                 "--max-jobs","100"]
        source=json.loads(plan.read_text(encoding="utf-8"))
        for _ in range(len(source["requests"])//100+2):
            result=subprocess.run(command,capture_output=True,text=True)
            if result.returncode:
                raise RuntimeError(result.stdout+result.stderr)
            manifest=json.loads((output/"asset-manifest.json").read_text(encoding="utf-8"))
            if not any(row["status"]=="queued" for row in manifest["assets"]):
                break
        assert len(manifest["assets"])==len(source["requests"])
        assert all(not row["original_architecture_verified"] for row in manifest["assets"])
        assert not any(row["status"]=="queued" for row in manifest["assets"])
        saved=(output/"asset-manifest.json").read_bytes()
        result=subprocess.run(command,capture_output=True,text=True)
        assert result.returncode==0
        assert (output/"asset-manifest.json").read_bytes()==saved
        assert len(list((output/"jobs").glob("*.json")))==len(source["requests"])
        print("PASS",plan.stem,len(manifest["assets"]),"Gebäude, Wiederaufnahme und unveränderte Ergebnisse")
        if os.name=="nt":
            import msvcrt
            with (output/".worker.lock").open("r+b") as lock:
                msvcrt.locking(lock.fileno(),msvcrt.LK_NBLCK,1)
                result=subprocess.run(command,capture_output=True,text=True)
                assert result.returncode==2
                msvcrt.locking(lock.fileno(),msvcrt.LK_UNLCK,1)
            result=subprocess.run(command,capture_output=True,text=True)
            assert result.returncode==0
            print("PASS",plan.stem,"paralleler Worker blockiert und anschließend fortsetzbar")
print("PASS echte CLI-Läufe ohne Bildgenerierungsdienst und ohne automatische Architekturfreigaben")
