# Modèle OCR de la bande des pièces d'identité

`ocrb.traineddata` : modèle Tesseract (LSTM, entier) entraîné sur la police
OCR-B des zones de lecture automatique (MRZ). Le serveur s'en sert pour lire la
photo envoyée par le téléphone dans le scan de « Ajouter une personne »
(`Admissions\InfoMeetings\IdScan\ZoneOcr`, `tesseract --tessdata-dir resources/ocr -l ocrb`).

- Source : https://github.com/Shreeshrii/tessdata_ocrb, fichier `ocrb_int.traineddata`
  (blob git `131557c152ac8de11867ed0573c01810f9076fee`, 1 453 578 octets), renommé.
- Licence : Apache-2.0.
