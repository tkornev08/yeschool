"""Isolated integration test; uses a temporary fake sendmail sink, never sends email."""
import tempfile,subprocess,os,time,json,urllib.request,urllib.parse,urllib.error
from pathlib import Path
root=Path(__file__).resolve().parents[1]
valid={'name':'Тест','phone':'+70000000000','language':'Английский','audience':'Взрослый','format':'Групповой','comment':'synthetic test','consent':'yes','website':''}
def call(port,data=None,headers=None):
 req=urllib.request.Request(f'http://127.0.0.1:{port}/api/send.php',data=None if data is None else urllib.parse.urlencode(data).encode(),headers=headers or {})
 try:r=urllib.request.urlopen(req,timeout=5)
 except urllib.error.HTTPError as e:r=e
 return r.status,json.load(r)
def check(port,data,code,headers=None):
 actual,obj=call(port,data,headers);assert actual==code,(actual,obj,code);assert obj['ok']==(code==200);print('PASS',port,code,obj['message'])
with tempfile.TemporaryDirectory() as temp:
 d=Path(temp); rate=d/'rate';rate.mkdir();cfg=d/'config.php';sink=d/'sink.sh';capture=d/'message.txt';sink.write_text(f'#!/bin/sh\ncat >> "{capture}"\nexit 0\n');sink.chmod(0o700)
 config={'enabled':True,'legal_approved':True,'origin':'http://127.0.0.1:8766','to':'recipient@example.invalid','from':'site@example.invalid','rate_secret':'test-only-'+'0'*40,'rate_dir':str(rate),'transport':'mail'}
 cfg.write_text('<?php return json_decode(base64_decode("'+__import__('base64').b64encode(json.dumps(config).encode()).decode()+'"), true);')
 env={**os.environ,'YESCHOOL_CONFIG':str(cfg)};proc=subprocess.Popen(['php','-d',f'sendmail_path={sink}','-S','127.0.0.1:8766','-t',str(root)],env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
 try:
  time.sleep(.5);check(8766,None,405);check(8766,{**valid,'phone':'123'},422);check(8766,{**valid,'consent':''},422);check(8766,{**valid,'website':'spam'},422);check(8766,{**valid,'language':'invalid'},422);check(8766,{**valid,'name':'a\r\nBcc: spam'},422);check(8766,valid,403,{'Origin':'https://example.invalid'});check(8766,valid,200);assert 'recipient@example.invalid' in capture.read_text();check(8766,valid,429)
  sink.write_text('#!/bin/sh\ncat >/dev/null\nexit 1\n');check(8766,{**valid,'comment':'failed'},502)
  sink.write_text(f'#!/bin/sh\ncat >> "{capture}"\nexit 0\n');check(8766,{**valid,'comment':'failed'},200)
  check(8766,{**valid,'comment':'4'},200);check(8766,{**valid,'comment':'5'},200);check(8766,{**valid,'comment':'6'},429)
  assert '70000000000' not in (rate/'rate.json').read_text();print('PASS synthetic mail sink, no plaintext phone in rate state')
 finally:proc.terminate();proc.wait()
check(8765,valid,503)
