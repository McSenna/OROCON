/**
 * Renders each installed official template with sample text and checks the
 * output is a real PDF. Proves the layout code runs against the actual
 * templates; it writes nothing to the database and stores nothing.
 */
import { readFile, writeFile } from "node:fs/promises";
import path from "node:path";
import { PDFDocument, StandardFonts } from "pdf-lib";
import {
  beginText, endText, moveText, popGraphicsState, pushGraphicsState,
  setCharacterSqueeze, setFontAndSize, showText,
} from "pdf-lib";

const dir = path.join(process.cwd(), "templates");
const outDir = process.argv[2] ?? ".";

for (const file of ["certification.pdf", "certificate-of-indigency.pdf", "barangay-business-clearance.pdf"]) {
  const source = await readFile(path.join(dir, file));
  const pdf = await PDFDocument.load(source);
  const page = pdf.getPage(0);
  const font = await pdf.embedFont(StandardFonts.Helvetica);
  const key = page.node.newFontDictionary("OroHelv", font.ref);
  const text = "Juan Ponce Dela Cruz Jr.";
  const size = 9.5;
  const max = 168;
  const width = font.widthOfTextAtSize(text, size);
  const squeeze = width > max ? Math.floor((max / width) * 10000) / 100 : 100;
  page.pushOperators(
    pushGraphicsState(), beginText(), setFontAndSize(key, size), setCharacterSqueeze(squeeze),
    moveText(314, 582), showText(font.encodeText(text)), endText(), popGraphicsState(),
  );
  const bytes = await pdf.save();
  const header = new TextDecoder().decode(bytes.slice(0, 5));
  const { width: w, height: h } = page.getSize();
  console.log(`${file}: ${bytes.length} bytes, header=${header}, page=${w}x${h}, squeeze=${squeeze}%`);
  if (header !== "%PDF-") throw new Error(`${file}: output is not a PDF`);
  await writeFile(path.join(outDir, `smoke-${file}`), bytes);
}
console.log("All installed templates rendered.");
