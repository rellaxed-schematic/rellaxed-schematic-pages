// Command shots pravi snimke cele strane za svaku page/post adresu iz urls.tsv,
// u širinama 1440 (desktop) i 390 (mobilni): <out>/<slug>-desktop.png i -mobile.png.
//
// Pre snimka čeka učitavanje fontova i skroluje do dna da bi se učitale lenje slike
// i pokrenule animacije pri skrolovanju. Koristi lokalni Chromium (ili drugi
// pregledač zasnovan na njemu, preko -browser ili CHROME_PATH).
package main

import (
	"bufio"
	"context"
	"flag"
	"fmt"
	"log"
	"net/url"
	"os"
	"os/exec"
	"path/filepath"
	"strconv"
	"strings"
	"time"

	"github.com/chromedp/cdproto/emulation"
	"github.com/chromedp/cdproto/runtime"
	"github.com/chromedp/chromedp"
)

type viewport struct {
	name   string
	width  int64
	height int64
	mobile bool
}

var viewports = []viewport{
	{"desktop", 1440, 900, false},
	{"mobile", 390, 844, true},
}

const mobileUA = "Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1"

// Skroluje do dna u koracima, čeka slike, vraća se na vrh. Vraća Promise.
const settleJS = `(async () => {
  await document.fonts.ready;
  const sleep = ms => new Promise(r => setTimeout(r, ms));
  let y = 0;
  for (let i = 0; i < 200; i++) {
    const h = document.documentElement.scrollHeight;
    if (y >= h) break;
    y += Math.floor(window.innerHeight * 0.6);
    window.scrollTo(0, y);
    await sleep(150);
  }
  window.scrollTo(0, document.documentElement.scrollHeight);
  await sleep(500);
  const imgs = Array.from(document.images);
  await Promise.all(imgs.map(img => img.complete ? null :
    new Promise(r => { img.addEventListener('load', r, {once:true}); img.addEventListener('error', r, {once:true}); setTimeout(r, 8000); })));
  await document.fonts.ready;
  window.scrollTo(0, 0);
  await sleep(3000);
  return imgs.length;
})()`

func main() {
	in := flag.String("in", "../../../migration/urls.tsv", "ulazni TSV iz tools/urls")
	out := flag.String("out", "../../../migration/shots/before", "izlazni folder")
	browser := flag.String("browser", os.Getenv("CHROME_PATH"), "putanja do Chromium-a (prazno = traži sam)")
	delay := flag.Duration("delay", 2*time.Second, "pauza između strana")
	only := flag.String("only", "", "samo adrese koje sadrže ovaj tekst")
	base := flag.String("base", "", "umesto TSV-a: osnovna adresa (npr. http://127.0.0.1:8080) za -paths")
	paths := flag.String("paths", "", "umesto TSV-a: putanje razdvojene zarezom (npr. /,/about/); ime snimka = putanja")
	hostRules := flag.String("host-rules", "", "Chromium --host-resolver-rules, npr. \"MAP example.com 127.0.0.1\" (da nijedan zahtev ne ode na živi sajt)")
	freeze := flag.Bool("freeze", true, "zamrzni animacije (prefers-reduced-motion i bez CSS animacija), za stabilno poređenje")
	flag.Parse()

	var urls []string
	var err error
	if *base != "" || *paths != "" {
		if *base == "" || *paths == "" {
			log.Fatal("-base i -paths se zadaju zajedno")
		}
		for _, p := range strings.Split(*paths, ",") {
			if p = strings.TrimSpace(p); p != "" {
				urls = append(urls, strings.TrimRight(*base, "/")+p)
			}
		}
	} else if urls, err = readURLs(*in, *only); err != nil {
		log.Fatal(err)
	}
	if err := os.MkdirAll(*out, 0o755); err != nil {
		log.Fatal(err)
	}

	path := *browser
	if path == "" {
		path = findBrowser()
	}
	if path == "" {
		log.Fatal("nije pronađen Chromium; zadaj -browser ili CHROME_PATH")
	}
	log.Printf("pregledač: %s, strana: %d", path, len(urls))

	opts := append(chromedp.DefaultExecAllocatorOptions[:],
		chromedp.ExecPath(path),
		chromedp.Flag("hide-scrollbars", true),
		chromedp.Flag("disable-brave-extension", true),
	)
	if *hostRules != "" {
		opts = append(opts, chromedp.Flag("host-resolver-rules", *hostRules))
	}
	actx, cancel := chromedp.NewExecAllocator(context.Background(), opts...)
	defer cancel()
	bctx, cancel := chromedp.NewContext(actx)
	defer cancel()
	if err := chromedp.Run(bctx); err != nil {
		log.Fatal(err)
	}

	failed := 0
	for i, u := range urls {
		slug := slugOf(u)
		for _, vp := range viewports {
			file := filepath.Join(*out, fmt.Sprintf("%s-%s.png", slug, vp.name))
			if err := shoot(bctx, u, vp, file, *freeze); err != nil {
				log.Printf("GREŠKA %s (%s): %v", u, vp.name, err)
				failed++
				continue
			}
			log.Printf("[%d/%d] %s", i+1, len(urls), file)
			time.Sleep(*delay)
		}
	}
	if failed > 0 {
		log.Fatalf("%d snimaka nije uspelo", failed)
	}
}

func shoot(parent context.Context, u string, vp viewport, file string, freeze bool) error {
	ctx, cancel := chromedp.NewContext(parent)
	defer cancel()
	ctx, cancel = context.WithTimeout(ctx, 120*time.Second)
	defer cancel()

	var buf []byte
	var n int
	actions := []chromedp.Action{
		emulation.SetDeviceMetricsOverride(vp.width, vp.height, 1, vp.mobile),
	}
	if vp.mobile {
		actions = append(actions,
			emulation.SetUserAgentOverride(mobileUA),
			emulation.SetTouchEmulationEnabled(true),
		)
	}
	actions = append(actions,
		emulation.SetEmulatedMedia().WithFeatures(reducedMotion(freeze)),
		chromedp.Navigate(u),
		chromedp.WaitReady("body", chromedp.ByQuery),
		chromedp.ActionFunc(func(ctx context.Context) error {
			if !freeze {
				return nil
			}
			return chromedp.Evaluate(freezeJS, nil).Do(ctx)
		}),
		chromedp.Evaluate(settleJS, &n, func(p *runtime.EvaluateParams) *runtime.EvaluateParams {
			return p.WithAwaitPromise(true)
		}),
		chromedp.FullScreenshot(&buf, 100), // 100 = PNG
	)
	if err := chromedp.Run(ctx, actions...); err != nil {
		return err
	}
	return os.WriteFile(file, buf, 0o644)
}

func readURLs(path, only string) ([]string, error) {
	f, err := os.Open(path)
	if err != nil {
		return nil, err
	}
	defer f.Close()
	var urls []string
	sc := bufio.NewScanner(f)
	sc.Buffer(make([]byte, 1<<20), 1<<20)
	for first := true; sc.Scan(); first = false {
		if first {
			continue
		}
		cols := strings.Split(sc.Text(), "\t")
		if len(cols) < 3 {
			continue
		}
		code, _ := strconv.Atoi(cols[1])
		if code != 200 || (cols[2] != "page" && cols[2] != "post") {
			continue
		}
		if only != "" && !strings.Contains(cols[0], only) {
			continue
		}
		urls = append(urls, cols[0])
	}
	return urls, sc.Err()
}

func slugOf(u string) string {
	p, err := url.Parse(u)
	if err != nil {
		return "unknown"
	}
	s := strings.Trim(p.Path, "/")
	if s == "" {
		return "home"
	}
	return strings.ReplaceAll(s, "/", "-")
}

func findBrowser() string {
	for _, name := range []string{"chromium", "chromium-browser", "google-chrome", "google-chrome-stable", "brave", "brave-browser"} {
		if p, err := exec.LookPath(name); err == nil {
			return p
		}
	}
	return ""
}

// freezeJS gasi CSS animacije i prelaze, da snimak ne zavisi od trenutka (npr. smenjivanje slika u heroju).
const freezeJS = `(() => {
  const s = document.createElement('style');
  s.textContent = '*,*::before,*::after{animation:none !important;transition:none !important}';
  document.head.appendChild(s);
})()`

func reducedMotion(on bool) []*emulation.MediaFeature {
	if !on {
		return nil
	}
	return []*emulation.MediaFeature{{Name: "prefers-reduced-motion", Value: "reduce"}}
}
