// Command urls popisuje adrese postojećeg sajta: čita wp-sitemap.xml i sve
// pod-sitemape, obilazi unutrašnje linkove sa svih strana i proverava WordPress
// varijante (/feed/, /category/*, /author/*, /wp-json/, /?p=ID).
// Rezultat je TSV: adresa, HTTP kod, tip, naslov, odredište preusmerenja i
// da li adresa postoji u WordPress-u (prema spisku -known: jedna adresa po redu).
//
// Sajt se samo čita; zahtevi idu redom, najviše jedan na -delay.
package main

import (
	"bufio"
	"encoding/xml"
	"flag"
	"fmt"
	"html"
	"io"
	"log"
	"net/http"
	"net/url"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
	"time"
)

type entry struct {
	InWP     string
	URL      string
	Code     int
	Type     string
	Title    string
	Location string
}

var (
	reHref      = regexp.MustCompile(`(?i)\s(?:href|src)\s*=\s*["']([^"'#][^"']*)["']`)
	reTitle     = regexp.MustCompile(`(?is)<title[^>]*>(.*?)</title>`)
	reBodyClass = regexp.MustCompile(`(?is)<body[^>]*\sclass\s*=\s*["']([^"']*)["']`)
	reLinkHdr   = regexp.MustCompile(`<([^>]+)>`)
	reSpace     = regexp.MustCompile(`\s+`)
	// Statički fajlovi se ne popisuju (njih hvata wget kopija).
	reStatic = regexp.MustCompile(`(?i)\.(css|js|mjs|map|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|otf|eot|pdf|zip|mp4|webm|mp3|json|xsl)$`)
)

type crawler struct {
	base     *url.URL
	client   *http.Client
	delay    time.Duration
	last     time.Time
	maxPages int

	seen    map[string]bool
	queue   []string
	hint    map[string]string // tip iz sitemap-a
	results map[string]*entry
}

func main() {
	site := flag.String("site", "", "koren sajta, npr. https://example.com/ (obavezno)")
	out := flag.String("out", "../../../migration/urls.tsv", "izlazni TSV")
	delay := flag.Duration("delay", 600*time.Millisecond, "razmak između zahteva")
	maxPages := flag.Int("max", 2000, "najviše adresa")
	knownPath := flag.String("known", "../../../migration/wp-known-urls.txt", "spisak adresa koje postoje u WordPress-u (prazno = kolona in_wp je „?”)")
	flag.Parse()
	if *site == "" {
		log.Fatal("zadaj -site")
	}

	base, err := url.Parse(*site)
	if err != nil {
		log.Fatal(err)
	}
	c := &crawler{
		base:  base,
		delay: *delay,
		client: &http.Client{
			Timeout: 30 * time.Second,
			CheckRedirect: func(*http.Request, []*http.Request) error {
				return http.ErrUseLastResponse
			},
		},
		maxPages: *maxPages,
		seen:     map[string]bool{},
		hint:     map[string]string{},
		results:  map[string]*entry{},
	}

	known, err := readKnown(*knownPath)
	if err != nil {
		log.Fatal(err)
	}

	c.readSitemaps(base.ResolveReference(&url.URL{Path: "/wp-sitemap.xml"}).String())

	// WordPress varijante koje uvek proveravamo.
	for _, p := range []string{"/", "/feed/", "/comments/feed/", "/wp-json/", "/category/", "/author/", "/blog/"} {
		c.enqueue(base.ResolveReference(&url.URL{Path: p}).String())
	}

	// Adrese poznate WordPress-u obilazimo i ako ih ništa ne linkuje.
	for k := range known {
		c.enqueue(k)
	}

	for len(c.queue) > 0 && len(c.results) < c.maxPages {
		u := c.queue[0]
		c.queue = c.queue[1:]
		c.visit(u)
	}
	if len(c.queue) > 0 {
		log.Printf("UPOZORENJE: dostignut limit od %d adresa, %d ostalo u redu", c.maxPages, len(c.queue))
	}

	for _, e := range c.results {
		switch {
		case known == nil:
			e.InWP = "?"
		case known[e.URL]:
			e.InWP = "da"
		default:
			e.InWP = "ne"
		}
	}
	// Odredište preusmerenja poznate adrese (npr. /?p=ID ili /?attachment_id=ID) je takođe u WordPress-u.
	for _, e := range c.results {
		if e.InWP == "da" && e.Location != "" {
			if t := c.results[e.Location]; t != nil && t.InWP == "ne" {
				t.InWP = "da"
			}
		}
	}
	for k := range known {
		if c.results[k] == nil {
			log.Printf("U WORDPRESS-U, NIJE PRONAĐENO NA SAJTU: %s", k)
			c.results[k] = &entry{URL: k, Type: "ostalo", Title: "(samo u WordPress-u, nije obiđeno)", InWP: "da"}
		}
	}
	if err := c.write(*out); err != nil {
		log.Fatal(err)
	}
}

func (c *crawler) wait() {
	if d := time.Until(c.last.Add(c.delay)); d > 0 {
		time.Sleep(d)
	}
	c.last = time.Now()
}

func (c *crawler) get(u string) (*http.Response, []byte, error) {
	c.wait()
	req, err := http.NewRequest("GET", u, nil)
	if err != nil {
		return nil, nil, err
	}
	req.Header.Set("User-Agent", "site-migration-inventory/1.0")
	resp, err := c.client.Do(req)
	if err != nil {
		return nil, nil, err
	}
	defer resp.Body.Close()
	body, err := io.ReadAll(io.LimitReader(resp.Body, 20<<20))
	return resp, body, err
}

type sitemapDoc struct {
	Sitemaps []struct {
		Loc string `xml:"loc"`
	} `xml:"sitemap"`
	URLs []struct {
		Loc string `xml:"loc"`
	} `xml:"url"`
}

func (c *crawler) readSitemaps(u string) {
	resp, body, err := c.get(u)
	if err != nil {
		log.Printf("sitemap %s: %v", u, err)
		return
	}
	c.results[u] = &entry{URL: u, Code: resp.StatusCode, Type: "ostalo", Title: "sitemap"}
	c.seen[u] = true
	var doc sitemapDoc
	if err := xml.Unmarshal(body, &doc); err != nil {
		log.Printf("sitemap %s: %v", u, err)
		return
	}
	for _, s := range doc.Sitemaps {
		c.readSitemaps(strings.TrimSpace(s.Loc))
	}
	typ := "ostalo"
	switch {
	case strings.Contains(u, "-posts-post-"):
		typ = "post"
	case strings.Contains(u, "-posts-page-"):
		typ = "page"
	case strings.Contains(u, "-taxonomies-category-"):
		typ = "category"
	case strings.Contains(u, "-users-"):
		typ = "author"
	}
	log.Printf("sitemap %s: %d adresa (%s)", u, len(doc.URLs), typ)
	for _, x := range doc.URLs {
		loc := strings.TrimSpace(x.Loc)
		if n, ok := c.normalize(loc, nil); ok {
			c.hint[n] = typ
			c.enqueue(n)
		}
	}
}

func (c *crawler) enqueue(u string) {
	if c.seen[u] {
		return
	}
	c.seen[u] = true
	c.queue = append(c.queue, u)
}

// normalize vraća apsolutnu adresu bez fragmenta ako je unutrašnja i nije statički fajl.
func (c *crawler) normalize(raw string, from *url.URL) (string, bool) {
	raw = html.UnescapeString(strings.TrimSpace(raw))
	if raw == "" || strings.HasPrefix(raw, "mailto:") || strings.HasPrefix(raw, "tel:") ||
		strings.HasPrefix(raw, "javascript:") || strings.HasPrefix(raw, "data:") {
		return "", false
	}
	p, err := url.Parse(raw)
	if err != nil {
		return "", false
	}
	if from != nil {
		p = from.ResolveReference(p)
	}
	if p.Scheme != "http" && p.Scheme != "https" {
		return "", false
	}
	host := strings.TrimPrefix(strings.ToLower(p.Hostname()), "www.")
	if host != strings.TrimPrefix(c.base.Hostname(), "www.") {
		return "", false
	}
	if strings.HasPrefix(p.Path, "/wp-content/") || strings.HasPrefix(p.Path, "/wp-includes/") ||
		strings.HasPrefix(p.Path, "/wp-admin/") || p.Path == "/xmlrpc.php" || p.Path == "/wp-login.php" ||
		strings.HasPrefix(p.Path, "/cdn-cgi/") {
		return "", false
	}
	if reStatic.MatchString(p.Path) && !strings.HasSuffix(p.Path, ".xml") {
		return "", false
	}
	// wp-json: beležimo samo koren i prvi nivo, ne ceo API.
	if strings.HasPrefix(p.Path, "/wp-json/") && strings.Count(strings.Trim(p.Path, "/"), "/") > 2 {
		return "", false
	}
	p.Fragment = ""
	if p.Path == "" {
		p.Path = "/"
	}
	// Od upita čuvamo samo one koji menjaju sadržaj u WordPress-u.
	if p.RawQuery != "" {
		q := p.Query()
		keep := url.Values{}
		for _, k := range []string{"p", "page_id", "attachment_id", "cat", "author", "s", "feed", "rest_route"} {
			if v := q.Get(k); v != "" {
				keep.Set(k, v)
			}
		}
		if len(keep) == 0 {
			return "", false
		}
		p.RawQuery = keep.Encode()
	}
	return p.String(), true
}

func classify(u, hint, bodyClass, ctype string) string {
	if hint != "" {
		return hint
	}
	p, _ := url.Parse(u)
	path := p.Path
	q := p.Query()
	switch {
	case strings.Contains(ctype, "xml") && (strings.HasSuffix(path, "/feed/") || q.Get("feed") != ""):
		return "feed"
	case strings.HasSuffix(path, "/feed/") || q.Get("feed") != "":
		return "feed"
	case strings.HasPrefix(path, "/category/") || q.Get("cat") != "":
		return "category"
	case strings.HasPrefix(path, "/author/") || q.Get("author") != "":
		return "author"
	}
	cls := " " + bodyClass + " "
	switch {
	case strings.Contains(cls, " attachment "):
		return "attachment"
	case strings.Contains(cls, " single-post "):
		return "post"
	case strings.Contains(cls, " page ") || strings.Contains(cls, " home "):
		return "page"
	case strings.Contains(cls, " category "):
		return "category"
	case strings.Contains(cls, " author "):
		return "author"
	}
	return "ostalo"
}

func (c *crawler) visit(u string) {
	resp, body, err := c.get(u)
	if err != nil {
		log.Printf("GREŠKA %s: %v", u, err)
		c.results[u] = &entry{URL: u, Code: 0, Type: "ostalo", Title: "greška: " + err.Error()}
		return
	}
	pu, _ := url.Parse(u)
	e := &entry{URL: u, Code: resp.StatusCode}
	ctype := resp.Header.Get("Content-Type")

	if loc := resp.Header.Get("Location"); loc != "" {
		if lu, err := url.Parse(loc); err == nil {
			e.Location = pu.ResolveReference(lu).String()
			if n, ok := c.normalize(loc, pu); ok {
				c.enqueue(n)
			}
		}
	}
	// Link zaglavlja: wp-json, shortlink (?p=ID), alternate.
	for _, h := range resp.Header.Values("Link") {
		for _, m := range reLinkHdr.FindAllStringSubmatch(h, -1) {
			if n, ok := c.normalize(m[1], pu); ok {
				c.enqueue(n)
			}
		}
	}

	bodyClass := ""
	if strings.Contains(ctype, "html") {
		if m := reTitle.FindSubmatch(body); m != nil {
			e.Title = clean(string(m[1]))
		}
		if m := reBodyClass.FindSubmatch(body); m != nil {
			bodyClass = string(m[1])
		}
		for _, m := range reHref.FindAllSubmatch(body, -1) {
			if n, ok := c.normalize(string(m[1]), pu); ok {
				c.enqueue(n)
			}
		}
	} else if strings.Contains(ctype, "xml") {
		// RSS: naslov kanala i linkovi stavki.
		if m := reTitle.FindSubmatch(body); m != nil {
			e.Title = clean(string(m[1]))
		}
		for _, m := range regexp.MustCompile(`<link>([^<]+)</link>`).FindAllSubmatch(body, -1) {
			if n, ok := c.normalize(string(m[1]), pu); ok {
				c.enqueue(n)
			}
		}
	} else if strings.Contains(ctype, "json") {
		e.Title = "JSON (" + ctype + ")"
	}
	e.Type = classify(u, c.hint[u], bodyClass, ctype)
	if strings.HasPrefix(pu.Path, "/wp-json") || pu.Query().Get("rest_route") != "" {
		e.Type = "ostalo"
	}
	c.results[u] = e
	log.Printf("%d %-8s %s", e.Code, e.Type, u)
}

func clean(s string) string {
	s = html.UnescapeString(s)
	s = reSpace.ReplaceAllString(s, " ")
	return strings.TrimSpace(strings.ReplaceAll(s, "\t", " "))
}

func (c *crawler) write(path string) error {
	if err := os.MkdirAll(filepath.Dir(path), 0o755); err != nil {
		return err
	}
	f, err := os.Create(path)
	if err != nil {
		return err
	}
	defer f.Close()
	w := bufio.NewWriter(f)
	fmt.Fprintln(w, "url\tcode\ttype\ttitle\tredirect_to\tin_wp")
	keys := make([]string, 0, len(c.results))
	for k := range c.results {
		keys = append(keys, k)
	}
	order := map[string]int{"page": 0, "post": 1, "category": 2, "author": 3, "feed": 4, "attachment": 5, "ostalo": 6}
	sort.Slice(keys, func(i, j int) bool {
		a, b := c.results[keys[i]], c.results[keys[j]]
		if order[a.Type] != order[b.Type] {
			return order[a.Type] < order[b.Type]
		}
		return a.URL < b.URL
	})
	for _, k := range keys {
		e := c.results[k]
		fmt.Fprintf(w, "%s\t%d\t%s\t%s\t%s\t%s\n", e.URL, e.Code, e.Type, e.Title, e.Location, e.InWP)
	}
	return w.Flush()
}

func readKnown(path string) (map[string]bool, error) {
	if path == "" {
		return nil, nil
	}
	b, err := os.ReadFile(path)
	if err != nil {
		return nil, err
	}
	m := map[string]bool{}
	for _, l := range strings.Split(string(b), "\n") {
		if l = strings.TrimSpace(l); l != "" && !strings.HasPrefix(l, "#") {
			m[l] = true
		}
	}
	return m, nil
}
