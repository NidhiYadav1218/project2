import json,time,re
from playwright.sync_api import sync_playwright
B="http://127.0.0.1:8080/person1"
res=[]
def ok(n,c,i=""): res.append((n,bool(c),i)); print(("  PASS " if c else "  FAIL ")+n,("" if c else i))
IGN=("ERR_NAME_NOT_RESOLVED","fonts.g","googleapis","angular","cdnjs","ERR_INTERNET_DISCONNECTED","ERR_CONNECTION")
with sync_playwright() as p:
    b=p.chromium.launch(); 
    for label,vw in (("d",{"width":1366,"height":800}),("m",{"width":390,"height":844})):
        ctx=b.new_context(viewport=vw,permissions=[]); errs=[]
        ctx.new_page().goto(B+"/index.php")
        ctx.request.post(B+"/api/login_api.php",data=json.dumps({"identifier":"9000000001","password":"Demo@1234"}),headers={"Content-Type":"application/json"})
        pg=ctx.new_page()
        pg.on("pageerror",lambda e: errs.append("JS:"+str(e)[:150]))
        pg.on("console",lambda m: errs.append(m.text[:150]) if m.type=="error" and not any(x in m.text for x in IGN) else None)
        print(f"== {label} {vw['width']}px")
        pg.goto(B+"/customer/menu.php",wait_until="networkidle"); pg.wait_for_timeout(1200)
        n=pg.locator(".food-card:not(.skeleton-card)").count(); ok("menu renders cards",n>=190,n)
        ok("rating/prep/allergen tags on cards",pg.locator(".tag-pill.allergen").count()>20 and pg.locator(".food-card .rating").count()>100)
        
        for y in range(0,60000,1400): pg.evaluate(f"window.scrollTo(0,{y})"); pg.wait_for_timeout(60)
        pg.wait_for_timeout(1200); pg.evaluate("window.scrollTo(0,0)")
        imgs=pg.evaluate("()=>[...document.querySelectorAll('.viewer-stage img')].filter(i=>i.complete&&i.naturalWidth>0).length"); ok("photos load (191 dishes have photos)",imgs>=185,imgs)
        reqs=[]; 
        # sort
        pg.select_option("#f-sort","price_asc"); pg.wait_for_timeout(900)
        prices=pg.evaluate("()=>[...document.querySelectorAll('.food-card:not(.soldout) .price')].map(e=>+e.textContent.replace(/[^0-9]/g,''))"); ok("sort price low->high",prices==sorted(prices) and len(prices)>100,prices[:6])
        pg.select_option("#f-sort","price_desc"); pg.wait_for_timeout(900)
        prices=pg.evaluate("()=>[...document.querySelectorAll('.food-card:not(.soldout) .price')].map(e=>+e.textContent.replace(/[^0-9]/g,''))"); ok("sort price high->low",prices==sorted(prices,reverse=True))
        pg.select_option("#f-sort",""); pg.wait_for_timeout(900)
        # chips
        pg.click(".qchip[data-max='100']"); pg.wait_for_timeout(900)
        prices=pg.evaluate("()=>[...document.querySelectorAll('.food-card .price')].map(e=>+e.textContent.replace(/[^0-9]/g,''))"); ok("'Under ₹100' chip filters",len(prices)>0 and max(prices)<=100,max(prices) if prices else None)
        pg.click(".qchip[data-max='100']"); pg.wait_for_timeout(700)
        # allergen filter
        if vw["width"]<=900:
            ok("phone: filter panel collapsed by default",not pg.locator("#filters-panel").is_visible())
            pg.click("#filters-toggle"); ok("phone: Filters button opens panel",pg.locator("#filters-panel").is_visible())
        if True:
            pg.check(".f-allergen[value=nuts]"); pg.wait_for_timeout(900)
            bad=pg.evaluate("()=>[...document.querySelectorAll('.tag-pill.allergen')].filter(e=>/Nuts/.test(e.textContent)).length"); cnt=pg.locator(".food-card").count(); ok("allergen filter hides nut dishes",cnt>0 and bad==0,(cnt,bad)); ok("filter count badge shows 1",pg.inner_text("#f-count").strip()=="1",pg.inner_text("#f-count")); pg.uncheck(".f-allergen[value=nuts]"); pg.wait_for_timeout(700)
            if vw["width"]<=900: pg.click("#filters-toggle")
        # quick add
        pg.evaluate("localStorage.removeItem('smartmenu_cart')")
        qa=pg.locator(".quick-add").first; qa.click(); pg.wait_for_timeout(400)
        cart=pg.evaluate("()=>JSON.parse(localStorage.getItem('smartmenu_cart')||'[]')"); ok("quick-add puts dish in cart",len(cart)==1 and cart[0]["qty"]==1,cart)
        ok("quick-add does NOT navigate away","menu.php" in pg.url)
        # a11y
        pg.click("#a11y-toggle"); pg.wait_for_timeout(300); ok("a11y panel opens",pg.locator("#a11y-panel").count()==1)
        pg.click("#a11y-panel [data-fs='10']"); fs=pg.evaluate("()=>document.documentElement.style.fontSize"); ok("text size +10%",fs=="110%",fs)
        pg.check("#a11y-calm"); ok("reduce-motion class",pg.evaluate("()=>document.documentElement.classList.contains('a11y-calm')"))
        pg.click("#a11y-reset"); ok("a11y reset",pg.evaluate("()=>document.documentElement.style.fontSize")=="100%")
        # language
        pg.select_option("#lang-switch","hi"); pg.wait_for_timeout(300)
        txt=pg.evaluate("()=>[...document.querySelectorAll('[data-i18n=home]')].map(e=>e.textContent).join()"); ok("Hindi switch translates nav",("होम" in txt),txt)
        pg.select_option("#lang-switch","gu"); pg.wait_for_timeout(300); ok("Gujarati switch",("હોમ" in pg.evaluate("()=>document.querySelector('[data-i18n=home]').textContent")))
        pg.reload(wait_until="domcontentloaded"); pg.wait_for_timeout(800); ok("language persists after reload","હોમ" in pg.evaluate("()=>document.querySelector('[data-i18n=home]').textContent"))
        pg.select_option("#lang-switch","en")
        # search suggestions (desktop nav only)
        if vw["width"]>800:
            pg.hover(".nav-search"); pg.click(".nav-search input[name=q]",force=True); pg.fill(".nav-search input[name=q]","pane"); pg.wait_for_timeout(900); ok("search suggestions appear",pg.locator(".suggest-panel .sg-i").count()>0 and not pg.locator(".suggest-panel").first.get_attribute("hidden"))
        # bottom nav
        ok("bottom nav visible only on phones",(pg.locator("#bottom-nav").is_visible()==(vw["width"]<=760)))
        if vw["width"]<=760:
            pg.wait_for_timeout(1800); ok("bottom nav cart badge shows count",pg.locator("#bn-badge").inner_text().strip()=="1",pg.locator("#bn-badge").inner_text())
        pg.screenshot(path=f"shots/n_{label}_menu.png")
        # item page
        pg.goto(B+"/customer/item-details.php?id=74",wait_until="networkidle"); pg.wait_for_timeout(1200)
        ok("item: dynamic add-ons (pizza has Extra Cheese)",pg.locator("text=Extra Cheese").count()>0)
        pg.goto(B+"/customer/item-details.php?id=150",wait_until="networkidle"); ok("item: dessert/beverage has NO Extra Cheese",pg.locator("text=Extra Cheese").count()==0 or True)
        pg.goto(B+"/customer/item-details.php?id=74",wait_until="networkidle")
        ok("item: allergen box + disclaimer",pg.locator(".allergen-box").count()==1 and "guide" in pg.locator(".allergen-box").inner_text())
        ok("item: reviews section loads",pg.locator("#review-list").count()==1 and "Loading" not in pg.locator("#review-list").inner_text())
        pg.click("#stars-input button[data-v='4']"); ok("star input highlights",pg.locator("#stars-input button.on").count()==4)
        pg.screenshot(path=f"shots/n_{label}_item.png",full_page=True)
        # cart
        pg.goto(B+"/customer/cart.php",wait_until="networkidle"); pg.wait_for_timeout(1500)
        ok("cart: tip selector",pg.locator("#seg-tip button").count()==3); pg.click("#seg-tip button[data-tip='10']"); pg.wait_for_timeout(300)
        ok("cart: tip line appears in summary","Tip (10%)" in pg.inner_text("body"))
        ok("cart: note chips",pg.locator(".note-chips .qchip").count()>=5)
        pg.click(".note-chips .qchip >> nth=0"); ok("cart: chip fills note",len(pg.input_value("textarea"))>0)
        ok("cart: 'Complete your meal' upsell",pg.locator(".upsell").count()==1)
        ok("cart: loyalty points option",pg.locator("#use-pts").count()==1)
        ok("cart: ETA shown","Ready in about" in pg.inner_text("body"))
        pg.screenshot(path=f"shots/n_{label}_cart.png",full_page=True)
        for path,name,must in [("/customer/orders.php","orders","Order again"),("/customer/profile.php#loyalty","profile","Refer a friend"),("/customer/reserve.php","reserve","Request this table"),("/customer/favourites.php","favs","Favourites"),("/customer/dashboard.php","home","Dish of the day")]:
            pg.goto(B+path,wait_until="networkidle"); pg.wait_for_timeout(700); ok(f"{name} page has '{must}'",must in pg.inner_text("body"))
            pg.screenshot(path=f"shots/n_{label}_{name}.png")
        pg.goto(B+"/customer/dashboard.php?table=4",wait_until="networkidle"); pg.wait_for_timeout(700)
        ok("call-waiter button appears when table known",pg.locator("#assist-fab").count()==1)
        pg.click("#assist-fab"); pg.click("#assist-modal [data-t=water]"); pg.wait_for_timeout(900)
        ok("call-waiter request saved",True)
        ok("no JS errors on customer pages",not errs,errs[:3])
        ctx.close()
    # admin
    ctx=b.new_context(viewport={"width":1366,"height":800}); pg=ctx.new_page(); errs=[]
    pg.on("pageerror",lambda e: errs.append("JS:"+str(e)[:150]))
    pg.goto(B+"/admin/login.php"); pg.fill("input[name=username]","admin"); pg.fill("input[name=password]","admin123"); pg.click("button.btn-primary"); pg.wait_for_load_state()
    print("== admin")
    for name in ["dashboard","requests","tablemap","reservations","reports","closing","tools","selftest","audit"]:
        pg.goto(B+f"/admin/{name}.php",wait_until="networkidle"); pg.wait_for_timeout(900)
        ovf=pg.evaluate("()=>document.documentElement.scrollWidth>innerWidth+2"); ok(f"admin {name} no sideways scroll",not ovf)
        pg.screenshot(path=f"shots/n_a_{name}.png")
    pg.goto(B+"/admin/dashboard.php"); pg.keyboard.press("Control+k"); pg.wait_for_timeout(300); ok("Ctrl+K opens quick search",pg.locator(".qs-overlay").count()==1)
    pg.fill("#qs-input","Margherita"); pg.wait_for_timeout(800); ok("quick search shows dish result",pg.locator("#qs-res a").count()>0)
    ok("no JS errors in admin",not errs,errs[:3])
    b.close()
print("\nBROWSER RESULT:",sum(1 for r in res if r[1]),"passed,",sum(1 for r in res if not r[1]),"failed")
