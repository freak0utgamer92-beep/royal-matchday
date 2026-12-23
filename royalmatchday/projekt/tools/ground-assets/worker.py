#!/usr/bin/env python3
"""Blueprint FM local architecture asset worker. Never treats OSM as a photo."""
import argparse, base64, hashlib, json, os, re, sys
from pathlib import Path

SCHEMA="blueprint-fm.asset-requests.v1"
IMAGE_EXT={".png",".jpg",".jpeg",".webp"}
def safe(v):
    return re.sub(r"[^a-zA-Z0-9_-]+","_",str(v))[:90].strip("_") or "unknown"
def ref_for(refdir, item):
    # Never infer the depicted building from a matching filename alone.
    if not item.get("reference_assignment_verified"):
        return None
    keys=["asset_"+str(ref.get("asset_id")) for ref in item.get("individual_references", [])
          if ref.get("scope")=="individual_building" and ref.get("asset_id")]
    for key in keys:
        if not key: continue
        for ext in (".png",".jpg",".jpeg",".webp"):
            p=refdir/(safe(key)+ext)
            if p.is_file(): return p
    return None
def prompt(item, target):
    tags=item.get("osm_tags") or {}
    name=item.get("name") or "Unbekanntes Gebäude"
    return (
      "Create a SINGLE isolated architectural game asset for a realistic football "
      "management simulation. Use the supplied real building reference photograph "
      "as the authoritative source. Faithfully retain the actual roof shape, facade, "
      "windows, entrances, building age, materials, colors and proportions. "
      "Do not invent glass facades, modernize, or add logos not visible in the photo. "
      "Use an elevated 3/4 isometric perspective, entire building visible, "
      "transparent background, no added UI text or labels, no scenery, no watermark. "
      "Preserve documented real signage and club colours; do not invent illegible lettering or unseen marks. "
      f"Fixed renderer camera contract: {json.dumps(item.get('rendering') or {}, ensure_ascii=False)}. "
      "If the reference is ambiguous, do not claim photogrammetric accuracy. "
      f"Object: {name}. Site: {target}. "
      f"OSM building tag: {tags.get('building','unknown')}. "
      "Use only documented properties below. Leave unknown properties unverified. "
      "Keep the real appearance identical across gameplay levels. "
      f"Individually documented architecture: {json.dumps(item.get('features') or {}, ensure_ascii=False)}. "
      f"Site identity: {json.dumps(item.get('site_source') or {}, ensure_ascii=False)}."

    )
def generate(reference, prompt_text, api_key, model):
    try: import requests
    except ImportError: raise RuntimeError("Installiere 'requests' mit: pip install requests")
    mime={".png":"image/png",".jpg":"image/jpeg",".jpeg":"image/jpeg",".webp":"image/webp"}[reference.suffix.lower()]
    with reference.open("rb") as f:
        response=requests.post(
            "https://api.openai.com/v1/images/edits",
            headers={"Authorization":"Bearer "+api_key},
            files={"image":(reference.name,f,mime)},
            data={"model":model,"prompt":prompt_text,"size":"1024x1024",
                  "background":"transparent","output_format":"png"},
            timeout=180)
    if response.status_code>=400:
        raise RuntimeError(f"Bild-API HTTP {response.status_code}: {response.text[:400]}")
    payload=response.json()
    result=payload.get("data") or []
    if not result or not result[0].get("b64_json"):
        raise RuntimeError("Bild-API hat kein PNG im erwarteten Format zurückgegeben")
    return base64.b64decode(result[0]["b64_json"],validate=True)
def run(args):
    data=json.loads(args.input.read_text(encoding="utf-8-sig"))
    if data.get("schema")!=SCHEMA or not isinstance(data.get("requests"),list):
        raise ValueError("Unbekanntes Auftragsformat; erwartet "+SCHEMA)
    if len(data["requests"])>10000: raise ValueError("Mehr als 10000 Aufträge")
    args.output.mkdir(parents=True,exist_ok=True)
    prior_path=args.output/"asset-manifest.json"
    previous={}
    if prior_path.is_file():
        old=json.loads(prior_path.read_text(encoding="utf-8-sig"))
        previous={row.get("job_key"):row for row in old.get("assets",[]) if row.get("job_key")}
    jobs=args.output/"jobs"
    jobs.mkdir(exist_ok=True)
    rows=[]
    processed=0
    for item in data["requests"]:
        if not isinstance(item,dict): continue
        oid=str(item.get("object_id") or "")
        if not oid: continue
        name=str(item.get("name") or "Unbenannt")
        tier=str(item.get("tier") or "")
        if tier not in ("club_candidate","sports_candidate","context"): continue
        reference=ref_for(args.references,item)
        reference_hash=hashlib.sha256(reference.read_bytes()).hexdigest() if reference else ""
        job_key=hashlib.sha256(json.dumps(["production-gates-v2",item.get("job_key") or oid,reference_hash,
                    item.get("analysis_ready"),item.get("analysis_findings"),item.get("reference_assignment_verified"),
                    prompt(item,data.get("target","club ground")),args.model,args.generate,bool(args.api_key)],ensure_ascii=False).encode()).hexdigest()
        prior=previous.get(job_key)
        task_file=jobs/(job_key+".json")
        if not prior and task_file.is_file():
            prior=json.loads(task_file.read_text(encoding="utf-8"))
        if prior and prior.get("status") in ("reference_missing","analysis_missing","awaiting_generation","already_approved_on_server","provider_missing"):
            rows.append(prior)
            continue
        if prior and prior.get("status")=="generation_error" and not args.retry_failed:
            rows.append(prior)
            continue
        if prior and prior.get("asset_file"):
            existing=args.output/Path(prior["asset_file"]).name
            if existing.is_file() and hashlib.sha256(existing.read_bytes()).hexdigest()==prior.get("asset_sha256"):
                rows.append(prior)
                continue
        row={"job_key":job_key,"object_id":oid,"name":name,"tier":tier,
             "source_id":str(item.get("source_id") or ""),
             "status":"reference_missing" if not reference else "awaiting_generation",
             "features":item.get("features") or {},
             "unknown_features":item.get("unknown_features") or [],
             "source_url":item.get("source_url") or "",
             "site_source":item.get("site_source"),
             "geography":item.get("geography") or {},
             "reference_sha256":reference_hash,
             "rendering":{"mode":"2d_sprite","camera":"fixed_oblique","appearance_independent_of_level":True},
             "reference":str(reference) if reference else None,
             "asset_file":None,"admin_review_required":True,
             "original_architecture_verified":False,
             "visual_analysis":{"status":"not_performed","reason":"Dieser CLI-Worker enthält kein Bildanalysemodell."},
             "manual_analysis_source":item.get("analysis_source","none")}
        if item.get("asset_status")=="approved":
            row.update(status="already_approved_on_server",server_asset_id=item.get("asset_id"))
        elif reference and not item.get("analysis_ready"):
            row["status"]="analysis_missing"
        elif processed>=args.max_jobs:
            row["status"]="queued"
        elif reference and args.generate:
            if not args.api_key:
                row["status"]="provider_missing"
            else:
                try:
                    png=generate(reference,prompt(item,data.get("target","club ground")),
                                 args.api_key,args.model)
                    filename=safe(oid)+"_"+hashlib.sha256(png).hexdigest()[:12]+".png"
                    (args.output/filename).write_bytes(png)
                    row["asset_file"]=filename
                    row["asset_sha256"]=hashlib.sha256(png).hexdigest()
                    row["status"]="generated_pending_review"
                except Exception as exc:
                    row["status"]="generation_error"
                    row["error"]=str(exc)[:500]
        row["production_prompt"]=prompt(item,data.get("target","club ground"))
        if row["status"]!="queued":
            temporary=task_file.with_suffix(".tmp")
            temporary.write_text(json.dumps(row,ensure_ascii=False,indent=2),encoding="utf-8")
            temporary.replace(task_file)
        rows.append(row)
        if row["status"] not in ("queued","already_approved_on_server"):
            processed+=1
    manifest={"schema":"blueprint-fm.asset-manifest.v1",
              "run_id":data.get("run_id"),"revision_id":data.get("revision_id"),
              "target":data.get("target"),"status":"pending_admin_review",
              "assets":rows}
    dest=args.output/"asset-manifest.json"
    temporary=dest.with_suffix(".json.tmp")
    temporary.write_text(json.dumps(manifest,ensure_ascii=False,indent=2),encoding="utf-8")
    temporary.replace(dest)
    counts={}
    for row in rows: counts[row["status"]]=counts.get(row["status"],0)+1
    print("Manifest:",dest)
    print("Ergebnis:",json.dumps(counts,ensure_ascii=False))
    return 0
def main():
    p=argparse.ArgumentParser(description="Blueprint FM – lokaler Architektur-Asset-Worker")
    p.add_argument("--input",type=Path,required=True,help="Exportierte blueprint-asset-requests-*.json")
    p.add_argument("--references",type=Path,default=Path("./references"))
    p.add_argument("--output",type=Path,default=Path("./output"))
    p.add_argument("--retry-failed",action="store_true",help="Fehlgeschlagene Bildaufträge gezielt erneut versuchen")
    p.add_argument("--max-jobs",type=int,default=100,help="Maximale Arbeitsschritte je Aufruf")
    p.add_argument("--generate",action="store_true",help="Bild-API verwenden (kostenpflichtig)")
    p.add_argument("--model",default="gpt-image-1")
    p.add_argument("--api-key",default=None,help="Optional; besser OPENAI_API_KEY setzen")
    a=p.parse_args()
    if not 1<=a.max_jobs<=1000:p.error("--max-jobs muss zwischen 1 und 1000 liegen")
    a.api_key=a.api_key or os.environ.get("OPENAI_API_KEY")
    a.output.mkdir(parents=True,exist_ok=True)
    a.lock_path=a.output/".worker.lock"
    with a.lock_path.open("a+b") as lock:
        if lock.seek(0,os.SEEK_END)==0:
            lock.write(b"0")
            lock.flush()
        lock.seek(0)
        try:
            if os.name=="nt":
                import msvcrt
                msvcrt.locking(lock.fileno(),msvcrt.LK_NBLCK,1)
            else:
                import fcntl
                fcntl.flock(lock.fileno(),fcntl.LOCK_EX|fcntl.LOCK_NB)
        except OSError:
            print("Ein Asset-Worker verarbeitet bereits dieses Ausgabeverzeichnis.",file=sys.stderr)
            return 2
        try:
            return run(a)
        except (ValueError,OSError,json.JSONDecodeError) as exc:
            print("Fehler:",exc,file=sys.stderr)
            return 2
        finally:
            lock.seek(0)
            if os.name=="nt":
                msvcrt.locking(lock.fileno(),msvcrt.LK_UNLCK,1)
            else:
                fcntl.flock(lock.fileno(),fcntl.LOCK_UN)

if __name__=="__main__":sys.exit(main())
