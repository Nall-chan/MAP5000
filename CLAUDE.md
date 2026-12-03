@.claude-rules/symcon-module-rules.md
@STATUS.md

# Diese Library: MAP5000 (Repo-Ordner noch „OII“)  

- Diese Library dient zur Anbindung von dem Modularen Alarm Panel MAP 5000 von Bosch Security Systems, via REST-API (ehemals OI²), an die Software Symcon. Sie stellt die notwendigen Module und Funktionen bereit, um das REST-API Protokoll der MAP in Symcon zu integrieren und zu steuern.
- Die Library ist so konzipiert, dass sie leicht erweiterbar ist, um fehlende Abschnitte bei der Erweiterung der REST-API Specs zu ergänzen.  
- Die Library hat keine Verbindung zu Bosch Security Systems; Hinweis dazu im Abschnitt „Rechtliche Hinweise“ der Haupt-README.
- Module: `MAP5000 IO`, `MAP5000 Configurator`, `MAP5000 Panel`, `MAP5000 Area`, `MAP5000 Internal Program`, `MAP5000 Device`; gemeinsame Konstanten und Zustandslogik in `libs/MAP5000Class.php`, Basisklasse der Kinder in `libs/MAP5000DeviceBase.php`. Präfix der Instanz-Funktionen `MAP5000`.
- Quellen:
  - https://www.boschbuildingtechnologies.com/lifesafetysystems/en/extranet/map-partners/  
  - REST-API-Specs: Ordner `docs` (gitignored, Partnerdokumente). `docs/README.md` fasst alle umsetzungsrelevanten Regeln mit Fundstelle zusammen; Textfassungen der PDFs und `RestApiInterface_1.4.0295.md` (Pfade/Schemas) liegen daneben.  
