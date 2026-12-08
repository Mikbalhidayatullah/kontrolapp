"""Extract reusable, recipient-free XML fragments from the approved BG reference."""

import json
import sys
from pathlib import Path
from xml.etree import ElementTree as ET
from zipfile import ZipFile

NS = "http://schemas.openxmlformats.org/spreadsheetml/2006/main"
ET.register_namespace("", NS)
ET.register_namespace("r", "http://schemas.openxmlformats.org/officeDocument/2006/relationships")


def extract(source: Path, destination: Path) -> None:
    with ZipFile(source) as archive:
        strings = ET.fromstring(archive.read("xl/sharedStrings.xml"))
        text = ["".join(item.itertext()) for item in strings]
        sheet = ET.fromstring(archive.read("xl/worksheets/sheet5.xml"))
        rows = {}
        retained_text_rows = {1, 2, 3, 4, 7, 9, 45, 53, 56, 57}
        for row in sheet.find(f"{{{NS}}}sheetData"):
            index = int(row.attrib["r"])
            if index > 57:
                continue
            for cell in list(row):
                if cell.tag != f"{{{NS}}}c":
                    row.remove(cell)
                    continue
                column = cell.attrib["r"].rstrip("0123456789")
                if len(column) > 1 or column > "I":
                    row.remove(cell)
                    continue
                value = cell.find(f"{{{NS}}}v")
                literal = text[int(value.text)] if cell.attrib.get("t") == "s" and value is not None else None
                for child in list(cell):
                    cell.remove(child)
                cell.attrib.pop("t", None)
                if index in retained_text_rows and literal is not None:
                    cell.set("t", "inlineStr")
                    inline = ET.SubElement(cell, f"{{{NS}}}is")
                    ET.SubElement(inline, f"{{{NS}}}t").text = literal
            rows[str(index)] = ET.tostring(row, encoding="unicode")
        columns = sheet.find(f"{{{NS}}}cols")
        for column in list(columns):
            if int(column.attrib["min"]) > 9:
                columns.remove(column)
        payload = {
            "source": "40.BG Tgl 04 Des 2026 2.xlsx / BG / A:I",
            "styles": archive.read("xl/styles.xml").decode("utf-8"),
            "theme": archive.read("xl/theme/theme1.xml").decode("utf-8"),
            "columns": ET.tostring(columns, encoding="unicode"),
            "rows": rows,
            "drawing": archive.read("xl/drawings/drawing1.xml").decode("utf-8"),
        }
        destination.mkdir(parents=True, exist_ok=True)
        (destination / "payment-bank.json").write_text(json.dumps(payload, ensure_ascii=True, indent=2) + "\n", encoding="utf-8")
        (destination / "payment-bank-logo.png").write_bytes(archive.read("xl/media/image1.png"))


if __name__ == "__main__":
    extract(Path(sys.argv[1]), Path(sys.argv[2]))
