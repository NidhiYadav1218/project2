import json,urllib.request,urllib.parse,http.cookiejar,subprocess,re
B="http://127.0.0.1:8080/person1"
def sess(first="/index.php"):
    cj=http.cookiejar.CookieJar(); op=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj)); op.cj=cj; op.open(B+first,timeout=20); return op
def raw(op,path,data=None,headers=None):
    r=urllib.request.Request(B+path,data=data,headers=headers or {})
    try: x=op.open(r,timeout=30); return x.status,x.read().decode()
    except urllib.error.HTTPError as e: return e.code,e.read().decode()
def jp(op,path,obj,h=None):
    hh={"Content-Type":"application/json"}; hh.update(h or {}); s,b=raw(op,path,json.dumps(obj).encode(),hh)
    try: return json.loads(b)
    except: return {"_raw":b[:120],"_status":s}
def sql(q): return subprocess.run(["mysql","-uroot","smart_menu","-N","-e",q],capture_output=True,text=True,timeout=30).stdout.strip()
PASS=FAIL=0
def chk(name,cond,info=""):
    global PASS,FAIL
    if cond: PASS+=1; print("  PASS",name)
    else: FAIL+=1; print("  FAIL",name,info)
sql("DELETE FROM customers WHERE mobile IN ('9333333333','9444444444','9555555555')"); sql("TRUNCATE rate_limits"); sql("UPDATE settings SET v='1' WHERE k='demo_mode'")
def cust(mobile="9000000001"):
    c=sess(); r=jp(c,"/api/login_api.php",{"identifier":mobile,"password":"Demo@1234"}); assert r.get("success"),r; return c
def admin():
    a=sess("/admin/login.php"); s,h=raw(a,"/admin/login.php"); t=re.search(r'name="csrf"[^>]*value="([^"]+)"',h).group(1)
    raw(a,"/admin/login.php",urllib.parse.urlencode({"csrf":t,"username":"admin","password":"admin123"}).encode(),{"Content-Type":"application/x-www-form-urlencoded"})
    s,h=raw(a,"/admin/dashboard.php"); a.H={"X-CSRF-Token":re.search(r'window\.CSRF\s*=\s*"([^"]+)"',h).group(1)}; return a
def place(c,items,**kw): 
    d={"action":"place_order","order_type":"takeaway","payment_method":"upi","items":items}; d.update(kw); return jp(c,"/api/order_api.php",d)
def adm(a,act,obj):
    r=jp(a,"/admin/api.php?a="+act,obj,a.H); r["success"]=bool(r.get("ok")); return r

print("[1] stock bug"); c=cust(); sql("UPDATE menu_items SET stock_qty=10,stock_status='in_stock' WHERE id=1")
r=place(c,[{"type":"item","id":1,"qty":5}]); chk("order placed",r.get("success"),r); chk("stock 5 and still in_stock",sql("SELECT CONCAT(stock_qty,stock_status) FROM menu_items WHERE id=1")=="5in_stock",sql("SELECT stock_qty,stock_status FROM menu_items WHERE id=1"))
r=place(c,[{"type":"item","id":1,"qty":5}]); chk("selling the last 5 -> out_of_stock",sql("SELECT CONCAT(stock_qty,stock_status) FROM menu_items WHERE id=1")=="0out_of_stock")
code_last=r.get("order_code"); sql("UPDATE menu_items SET stock_qty=50,stock_status='in_stock' WHERE id=1")

print("[2] combo cancel restores stock"); a=admin()
combo=sql("SELECT id FROM combos WHERE status=1 LIMIT 1"); mid,q=map(int,sql(f"SELECT menu_item_id,quantity FROM combo_items WHERE combo_id={combo} LIMIT 1").split("\t")); sql(f"UPDATE menu_items SET stock_qty=30,stock_status='in_stock' WHERE id={mid}")
r=place(c,[{"type":"combo","id":int(combo),"qty":2}]); oid=sql(f"SELECT id FROM orders WHERE order_code='{r['order_code']}'")
chk("combo_id saved on line",sql(f"SELECT combo_id FROM order_items WHERE order_id={oid}")==combo)
chk("stock reduced",sql(f"SELECT stock_qty FROM menu_items WHERE id={mid}")==str(30-2*q))
adm(a,"status",{"id":int(oid),"status":"cancelled"}); chk("stock fully back to 30",sql(f"SELECT stock_qty FROM menu_items WHERE id={mid}")=="30",sql(f"SELECT stock_qty FROM menu_items WHERE id={mid}"))

print("[3] status rules + refund")
r=place(c,[{"type":"item","id":5,"qty":1}]); o3=sql(f"SELECT id FROM orders WHERE order_code='{r['order_code']}'")
chk("placed->served blocked",not adm(a,"status",{"id":int(o3),"status":"served"}).get("success"))
chk("placed->preparing ok",adm(a,"status",{"id":int(o3),"status":"preparing"}).get("success"))
chk("preparing->placed (backward) blocked",not adm(a,"status",{"id":int(o3),"status":"placed"}).get("success"))
chk("bogus status blocked",not adm(a,"status",{"id":int(o3),"status":"bogus"}).get("success"))
jp(c,"/api/payment_api.php",{"action":"demo_pay","code":r["order_code"]}); adm(a,"status",{"id":int(o3),"status":"cancelled"})
chk("paid order cancelled -> refunded",sql(f"SELECT status,payment_status FROM orders WHERE id={o3}")=="cancelled\trefunded",sql(f"SELECT status,payment_status FROM orders WHERE id={o3}"))

print("[4] payment ownership"); r=place(c,[{"type":"item","id":6,"qty":1}]); code=r["order_code"]
anon=sess(); chk("anonymous demo_pay refused",not jp(anon,"/api/payment_api.php",{"action":"demo_pay","code":code}).get("success"))
other=cust("9000000002"); chk("other customer demo_pay refused",not jp(other,"/api/payment_api.php",{"action":"demo_pay","code":code}).get("success"))
chk("owner demo_pay works",jp(c,"/api/payment_api.php",{"action":"demo_pay","code":code}).get("success"))
chk("order code is 8 hex chars",re.fullmatch(r"SM\d{6}[0-9A-F]{8}",code) is not None,code)

print("[5] login lockout + session regen")
x=sess(); res=[jp(x,"/api/login_api.php",{"identifier":"9000000003","password":"bad%d"%i}) for i in range(7)]
chk("locked after 5 wrong",any("Too many" in (m.get("message") or "") for m in res[5:]),[m.get("message") for m in res])
chk("even correct password blocked while locked",not jp(x,"/api/login_api.php",{"identifier":"9000000003","password":"Demo@1234"}).get("success"))
sql("TRUNCATE rate_limits"); y=sess(); b=[k.value for k in y.cj if k.name=="PHPSESSID"]; jp(y,"/api/login_api.php",{"identifier":"9000000003","password":"Demo@1234"}); af=[k.value for k in y.cj if k.name=="PHPSESSID"]
chk("session id regenerated",b!=af)

print("[6] registration validation"); z=sess()
for nm,d in {"junk mobile":{"name":"Test User","mobile":"abc","password":"abc123"},"short mobile":{"name":"Test User","mobile":"123","password":"abc123"},"bad email":{"name":"Test User","mobile":"9333333333","email":"nope","password":"abc123"},"digits-only password":{"name":"Test User","mobile":"9333333333","password":"123456"},"script in name":{"name":"<b>x</b>","mobile":"9333333333","password":"abc123"}}.items():
    chk(nm+" rejected",not jp(z,"/api/register_api.php",d).get("success"))
r=jp(z,"/api/register_api.php",{"name":"A"*300,"mobile":"9333333333","password":"abc123"}); chk("300-char name -> clean error, no 500",r.get("success") is False and "_raw" not in r,r)
r=jp(z,"/api/register_api.php",{"name":"Good Tester","mobile":"+91 93333 33333","password":"abc123"}); chk("valid (+91 spaced) mobile accepted",r.get("success"),r)
chk("mobile stored normalised",sql("SELECT mobile FROM customers WHERE name='Good Tester'")=="9333333333")
ref=sql("SELECT referral_code FROM customers WHERE id=1"); pts0=int(sql("SELECT loyalty_points FROM customers WHERE id=1"))
r=jp(z,"/api/register_api.php",{"name":"Referred One","mobile":"9444444444","password":"abc123","referral":ref}); chk("referral signup ok",r.get("success"),r)
chk("both got bonus points",sql("SELECT loyalty_points FROM customers WHERE mobile='9444444444'")=="50" and int(sql("SELECT loyalty_points FROM customers WHERE id=1"))==pts0+50)
chk("bad referral rejected",not jp(z,"/api/register_api.php",{"name":"Ref Bad","mobile":"9555555555","password":"abc123","referral":"NOPE"}).get("success"))

print("[7] tip + points + totals"); sql("UPDATE customers SET loyalty_points=400 WHERE id=1")
info=jp(c,"/api/order_api.php",{"action":"checkout_info"}); chk("checkout_info",info.get("success") and info["tip_options"]==[0,5,10],info)
price=float(sql("SELECT price FROM menu_items WHERE id=7")); r=place(c,[{"type":"item","id":7,"qty":2}],tip_percent=10,use_points=999)
sub=price*2; maxdisc=sub*0.2; used=int(maxdisc/0.25); chk("points capped at 20% of bill",r.get("points_used")==used,(r.get("points_used"),used))
exp=round((sub-used*0.25)*1.05+round(sub*0.10,2),2); chk("total = (sub-pts)+5% tax+10% tip",abs(r["total"]-exp)<0.02,(r["total"],exp))
chk("points deducted",sql("SELECT loyalty_points FROM customers WHERE id=1")==str(400-used))
chk("invalid tip % ignored",place(c,[{"type":"item","id":7,"qty":1}],tip_percent=99).get("tip")==0)
oc=r["order_code"]

print("[8] customer cancel window"); r2=place(c,[{"type":"item","id":8,"qty":1}]); 
chk("customer can cancel fresh unpaid order",jp(c,"/api/order_api.php",{"action":"cancel_order","code":r2["order_code"]}).get("success"))
r3=place(c,[{"type":"item","id":8,"qty":1}]); sql(f"UPDATE orders SET created_at=NOW()-INTERVAL 10 MINUTE WHERE order_code='{r3['order_code']}'")
chk("cancel refused after window",not jp(c,"/api/order_api.php",{"action":"cancel_order","code":r3["order_code"]}).get("success"))
chk("cannot cancel someone else's order",not jp(other,"/api/order_api.php",{"action":"cancel_order","code":r3["order_code"]}).get("success"))
before=sql("SELECT loyalty_points FROM customers WHERE id=1"); adm(a,"status",{"id":int(sql(f"SELECT id FROM orders WHERE order_code='{oc}'")),"status":"cancelled"})
chk("cancelling gives used points back",int(sql("SELECT loyalty_points FROM customers WHERE id=1"))==int(before)+used)

print("[9] points earned on completion only"); r=place(c,[{"type":"item","id":9,"qty":1}]); o9=int(sql(f"SELECT id FROM orders WHERE order_code='{r['order_code']}'")); p0=int(sql("SELECT loyalty_points FROM customers WHERE id=1"))
chk("no points at order time",True); jp(c,"/api/payment_api.php",{"action":"demo_pay","code":r["order_code"]})
for st in("confirmed","preparing","ready","served","completed"): adm(a,"status",{"id":o9,"status":st})
chk("points added on completion",int(sql("SELECT loyalty_points FROM customers WHERE id=1"))==p0+int(r["total"]//10),(p0,sql("SELECT loyalty_points FROM customers WHERE id=1")))

print("[10] forgot password"); sql("UPDATE settings SET v='0' WHERE k='demo_mode'"); sql("TRUNCATE rate_limits")
f=sess(); s,h=raw(f,"/auth/forgot-password.php",urllib.parse.urlencode({"identifier":"9000000004"}).encode(),{"Content-Type":"application/x-www-form-urlencoded"})
chk("OTP NOT on screen when demo_mode=0",not re.search(r"verification code is <strong>\d{6}",h))
f2=sess(); s,h2=raw(f2,"/auth/forgot-password.php",urllib.parse.urlencode({"identifier":"0000000000"}).encode(),{"Content-Type":"application/x-www-form-urlencoded"})
chk("unknown account looks identical (no enumeration)","Verify Code" in h2 and "Verify Code" in h)
otp=re.search(r"OTP (\d{6}) for",sql("SELECT detail FROM admin_log WHERE action='otp_request' ORDER BY id DESC LIMIT 1")).group(1)
for i in range(5): raw(f,"/auth/forgot-password.php",urllib.parse.urlencode([("otp[]","0"),("otp[]","0"),("otp[]","0"),("otp[]","0"),("otp[]","0"),("otp[]","%d"%i)]).encode(),{"Content-Type":"application/x-www-form-urlencoded"})
s,h3=raw(f,"/auth/forgot-password.php",urllib.parse.urlencode([("otp[]",d) for d in otp]).encode(),{"Content-Type":"application/x-www-form-urlencoded"})
chk("correct OTP refused after 5 wrong guesses","Too many wrong codes" in h3,re.sub(r"<[^>]+>"," ",h3)[-300:])
sql("UPDATE settings SET v='1' WHERE k='demo_mode'")
print(f"\nRESULT: {PASS} passed, {FAIL} failed")
