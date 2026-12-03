const { execSync } = require("child_process");
const https = require("https");
const fs = require("fs");
const path = require("path");

const MOCKS_DIR = path.join(__dirname, "..", "tests", "mocks");
const KEY_PATH = path.join(__dirname, "key.pem");
const CERT_PATH = path.join(__dirname, "cert.pem");

// Auto-generate self-signed certificates if they don't exist
if (!fs.existsSync(KEY_PATH) || !fs.existsSync(CERT_PATH)) {
  console.log("Generating self-signed certificates...");
  execSync(
    `openssl req -x509 -newkey rsa:2048 -keyout ${KEY_PATH} -out ${CERT_PATH} ` +
    `-days 365 -nodes -subj '/CN=mock-server' ` +
    `-addext 'subjectAltName=DNS:openlibrary.org,DNS:covers.openlibrary.org,DNS:gutendex.com'`
  );
}

const server = https.createServer(
  { key: fs.readFileSync(KEY_PATH), cert: fs.readFileSync(CERT_PATH) },
  (req, res) => {
    const host = req.headers.host?.split(":")[0] || "openlibrary.org";
    const url = new URL(req.url, `https://${host}`);

    // Try direct file path first (e.g. /books/OL2055137M.json)
    let filePath = path.join(MOCKS_DIR, host, url.pathname);

    // Handle openlibrary search: /search.json?q=Title Author&limit=10 -> search/Title-Author.json
    if (url.pathname === "/search.json" && url.searchParams.has("q")) {
      const query = url.searchParams.get("q").replace(/\s+/g, "-");
      filePath = path.join(MOCKS_DIR, host, "search", `${query}.json`);
    }

    // Handle gutendex search: /books?search=... -> always return search/Asimov.json
    // (MUI Autocomplete triggers additional searches with the full selected label)
    if (host === "gutendex.com" && ["/books", "/books/"].includes(url.pathname) && url.searchParams.has("search")) {
      filePath = path.join(MOCKS_DIR, host, "search", "Asimov.json");
    }

    // The API fetches every book of the fixtures: serve the default edition, work and author for unknown ones
    if (!fs.existsSync(filePath) && host === "openlibrary.org") {
      const fallback = {
        books: "books/OL2055137M.json",
        works: "works/OL1963268W.json",
        authors: "authors/OL235668A.json",
      }[url.pathname.split("/")[1]];
      if (fallback) {
        filePath = path.join(MOCKS_DIR, host, fallback);
      }
    }

    // Serve the same cover whatever the requested size (S, M or L)
    if (!fs.existsSync(filePath) && host === "covers.openlibrary.org" && url.pathname.startsWith("/b/id/")) {
      filePath = path.join(MOCKS_DIR, host, "b", "id", "4066031-M.jpg");
    }

    if (fs.existsSync(filePath)) {
      const ext = path.extname(filePath);
      res.writeHead(200, {
        "Content-Type": ext === ".json" ? "application/json" : "image/jpeg",
      });
      res.end(fs.readFileSync(filePath));
    } else {
      console.warn(`404: ${host}${req.url} (tried ${filePath})`);
      res.writeHead(404);
      res.end("Not found");
    }
  }
);

server.listen(443, () => console.log("Mock HTTPS server running on port 443"));
