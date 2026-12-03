/* Dark mode + login buttons — runs on every page, no jQuery needed */
(function(){
  var KEY="theme";
  function saved(){ try{ return localStorage.getItem(KEY); }catch(e){ return null; } }
  function save(dark){ try{ if(dark) localStorage.setItem(KEY,"dark"); else localStorage.removeItem(KEY); }catch(e){} }
  var btn=document.getElementById("themeBtn");
  function paint(){
    var dark=document.body.classList.contains("dark-mode");
    if(btn){ btn.textContent=dark?"☀️":"🌙"; btn.setAttribute("aria-label",dark?"Switch to light mode":"Switch to dark mode"); btn.title=btn.getAttribute("aria-label"); }
  }
  if(saved()==="dark") document.body.classList.add("dark-mode");
  paint();
  if(btn) btn.addEventListener("click",function(){
    save(document.body.classList.toggle("dark-mode"));
    paint();
  });

  var li=document.getElementById("loginbtn"), lo=document.getElementById("logoutbtn");

  function loggedIn(){
    if(window.Store && typeof Store.isLoggedIn==="function" && Store.isLoggedIn()) return true;
    try{ return sessionStorage.getItem("islogin")==="email"; }catch(e){ return false; }
  }

  function paintLogin(){
    var on=loggedIn();
    if(li) li.style.display=on?"none":"flex";
    if(lo) lo.style.display=on?"inline-block":"none";
  }

  paintLogin();

  // The PHP session is checked a moment after the page opens.
  if(window.Store && Store.ready){
    Store.ready.then(paintLogin);
    Store.onAuthChanged=paintLogin;
  }

  if(typeof window.Logout!=="function") window.Logout=function(){
    var go=function(){
      try{
        sessionStorage.removeItem("islogin");
        sessionStorage.removeItem("userToken");
        sessionStorage.removeItem("userName");
        sessionStorage.removeItem("adminLoggedIn");
      }catch(e){}
      location.assign("login.html");
    };
    if(window.Store && Store.logout) Store.logout().then(go,go);
    else go();
  };
})();
