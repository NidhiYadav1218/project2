import sys,json
from playwright.sync_api import sync_playwright
B="http://127.0.0.1:8080/person1"
pages=sys.argv[2:] or ["/customer/dashboard.php"]
w=int(sys.argv[1])
with sync_playwright() as p:
    b=p.chromium.launch(); c=b.new_context(viewport={"width":w,"height":800}); c.new_page().goto(B+"/index.php")
    for path in pages:
        pg=c.new_page(); pg.goto(B+path,wait_until="domcontentloaded"); pg.wait_for_timeout(1200)
        r=pg.evaluate("""()=>({docW:document.documentElement.scrollWidth,vw:innerWidth,
          wide:[...document.querySelectorAll('body *')].filter(e=>{const r=e.getBoundingClientRect();return r.right>innerWidth+2&&r.width>0&&getComputedStyle(e).position!=='fixed'}).slice(0,8).map(e=>e.tagName.toLowerCase()+'.'+String(e.className).split(' ').slice(0,2).join('.')+' r='+Math.round(e.getBoundingClientRect().right)+' w='+Math.round(e.getBoundingClientRect().width)),
          navH:(document.querySelector('.navbar')||{getBoundingClientRect:()=>({height:0})}).getBoundingClientRect().height})""")
        print(path,w,json.dumps(r)); pg.close()
    b.close()
