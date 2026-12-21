exec(open("regress.py").read().split('print("[1] stock bug")')[0])
from datetime import datetime,timedelta
import csv,io
sql("TRUNCATE rate_limits")
def alogin(user,pw):
    a=sess("/admin/login.php"); s,h=raw(a,"/admin/login.php"); t=re.search(r'name="csrf"[^>]*value="([^"]+)"',h).group(1)
    s,b=raw(a,"/admin/login.php",urllib.parse.urlencode({"csrf":t,"username":user,"password":pw}).encode(),{"Content-Type":"application/x-www-form-urlencoded"})
    s,h=raw(a,"/admin/settings.php"); m=re.search(r'window\.CSRF\s*=\s*"([^"]+)"',h)
    if not m: s,h=raw(a,"/admin/kitchen.php"); m=re.search(r'window\.CSRF\s*=\s*"([^"]+)"',h)
    a.H={"X-CSRF-Token":m.group(1)} if m else {}; a.tok=m.group(1) if m else ""; return a
def ap(a,act,obj): 
    r=jp(a,"/admin/api.php?a="+act,obj,a.H); return r
def page(a,p):
    s,h=raw(a,"/admin/"+p); return s,h,len(re.findall(r"Warning:|Fatal error|Notice:|Deprecated:|Undefined (variable|index|array key)|SQLSTATE",h))
own=alogin("admin","admin123")

own=alogin("admin","admin123"); st=alogin("t_staff","Test@1234"); c=cust(); today=datetime.now().strftime("%Y-%m-%d"); o=sql("SELECT id FROM orders ORDER BY id DESC LIMIT 1")
print("[9] tools")
def tpost(a,tab,data,files=None):
    s,h=raw(a,f"/admin/tools.php?tab={tab}"); m=re.search(r'name="csrf"[^>]*value="([^"]+)"',h); t=m.group(1) if m else ""; data=dict(data,csrf=t)
    if files:
        bd="----x"; body=b""
        for k,v in data.items(): body+=f'--{bd}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
        body+=f'--{bd}\r\nContent-Disposition: form-data; name="csv"; filename="m.csv"\r\nContent-Type: text/csv\r\n\r\n'.encode()+files+f'\r\n--{bd}--\r\n'.encode()
        return raw(a,f"/admin/tools.php?tab={tab}",body,{"Content-Type":"multipart/form-data; boundary="+bd})
    return raw(a,f"/admin/tools.php?tab={tab}",urllib.parse.urlencode(data).encode(),{"Content-Type":"application/x-www-form-urlencoded"})
mg=alogin("t_manager","Test@1234")
p0=float(sql("SELECT price FROM menu_items WHERE id=20")); tpost(mg,"bulk",{"act":"price","percent":"10","category":"0"}); p1=float(sql("SELECT price FROM menu_items WHERE id=20"))
chk("bulk +10% price",p1==round(p0*1.1),(p0,p1)); tpost(mg,"bulk",{"act":"price","percent":"-9.09","category":"0"})
s,h=tpost(mg,"bulk",{"act":"price","percent":"500","category":"0"}); chk("bulk price +500% refused",float(sql("SELECT price FROM menu_items WHERE id=20"))<p0*1.5)
s,h=tpost(st,"bulk",{"act":"price","percent":"10","category":"0"}); chk("staff cannot use tools (403)",s==403)
cat=sql("SELECT category_id FROM menu_items WHERE id=30"); tpost(mg,"bulk",{"act":"stock","category":cat,"mode":"out"}); chk("bulk sold-out",sql(f"SELECT COUNT(*) FROM menu_items WHERE category_id={cat} AND stock_status='in_stock'")=="0")
tpost(mg,"bulk",{"act":"stock","category":cat,"mode":"in","qty":"40"}); chk("bulk back-in-stock",sql(f"SELECT COUNT(*) FROM menu_items WHERE category_id={cat} AND stock_status='out_of_stock'")=="0")
s,b=raw(mg,"/admin/tools.php?tab=csv&export=1"); rows=list(csv.reader(io.StringIO(b.lstrip("\ufeff")))); chk("menu CSV export has every dish",len(rows)-1==int(sql("SELECT COUNT(*) FROM menu_items")),len(rows))
catname=sql("SELECT name FROM categories LIMIT 1")
imp=("id,category,name,price,stock_qty\n"+f"20,{rows[1][1]},x,99,12\n"+f",{catname},Test Import Dish,123,30\n"+f",{catname},test import dish,150,30\n"+f",NoSuchCuisine,Ghost,50,5\n"+f",{catname},Bad Price,-5,5\n").encode()
s,h=tpost(mg,"csv",{"act":"import"},imp)
chk("import: 1 created, duplicate name updated not duplicated",sql("SELECT COUNT(*) FROM menu_items WHERE LOWER(name)='test import dish'")=="1" and sql("SELECT price FROM menu_items WHERE LOWER(name)='test import dish'")=="150.00",sql("SELECT price FROM menu_items WHERE LOWER(name)='test import dish'"))
chk("import: unknown cuisine + bad price skipped, reported","Ghost" in h and "Bad Price" in h)
chk("import: id row updated",sql("SELECT CONCAT(price,'/',stock_qty) FROM menu_items WHERE id=20")=="99.00/12")
s,h=tpost(mg,"csv",{"act":"import"},b"foo,bar\n1,2\n"); chk("import: missing columns refused","needs a" in h)
sql("DELETE FROM menu_items WHERE LOWER(name)='test import dish'"); sql(f"UPDATE menu_items SET price={p0},stock_qty=50 WHERE id=20")
chk("allergen edit via API",ap(mg,"set_allergens",{"id":5,"allergens":["nuts","soy"]}).get("ok") and sql("SELECT allergens FROM menu_items WHERE id=5")=="nuts,soy")
chk("allergen 'none' via API",ap(mg,"set_allergens",{"id":5,"allergens":[],"none":True}).get("ok") and sql("SELECT allergens FROM menu_items WHERE id=5")=="none")
chk("allergen junk values ignored",ap(mg,"set_allergens",{"id":5,"allergens":["nuts","<script>"]}).get("ok") and sql("SELECT allergens FROM menu_items WHERE id=5")=="nuts")
s,h,w=page(mg,"tools.php?tab=similar"); chk("look-alike finder renders",s==200 and w==0)
s,b=raw(own,f"/admin/tools.php?tab=backup&download=1&t={own.tok}"); chk("owner backup is a valid SQL dump","CREATE TABLE `orders`" in b and "INSERT INTO `menu_items`" in b and "rate_limits" not in b,b[:80])
s,b=raw(own,"/admin/tools.php?tab=backup&download=1&t=wrong"); chk("backup refuses bad token",s==419)
s,b=raw(mg,f"/admin/tools.php?tab=backup&download=1&t={mg.tok}"); chk("manager cannot download backup",s==403)

print("[10] self-test page"); s,h,w=page(own,"selftest.php"); chk("self-test runs",s==200 and "Passed" in h and w==0)
chk("self-test flags demo mode / https / default pw","Demo payment mode" in h and "HTTPS" in h)
fails=re.findall(r"❌ ([^<]+)</span>",h); print("   self-test FAIL lines:",fails)

print("[11] admin login lockout")
sql("TRUNCATE rate_limits"); x=sess("/admin/login.php")
for i in range(7):
    s,h=raw(x,"/admin/login.php",urllib.parse.urlencode({"csrf":re.search(r'name="csrf"[^>]*value="([^"]+)"',raw(x,"/admin/login.php")[1]).group(1),"username":"admin","password":"bad%d"%i}).encode(),{"Content-Type":"application/x-www-form-urlencoded"})
chk("locked out after 5 bad tries",("Too many" in h)); y=sess("/admin/login.php")  # fresh cookie must still be locked (DB based)
s,h=raw(y,"/admin/login.php",urllib.parse.urlencode({"csrf":re.search(r'name="csrf"[^>]*value="([^"]+)"',raw(y,"/admin/login.php")[1]).group(1),"username":"admin","password":"admin123"}).encode(),{"Content-Type":"application/x-www-form-urlencoded"})
chk("new cookie does NOT reset the lockout (correct password still refused)","Too many" in h)
sql("TRUNCATE rate_limits")
print(f"\nRESULT: {PASS} passed, {FAIL} failed")
