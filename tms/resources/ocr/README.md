# Modèle OCR de la bande des pièces d'identité

`ocrb.traineddata.gz` : modèle Tesseract (LSTM, entier) entraîné sur la police
OCR-B des zones de lecture automatique (MRZ), lu sur le téléphone par le scan
de « Ajouter une personne » et servi par Octopus depuis `build/ocr`.

- Source : https://github.com/Shreeshrii/tessdata_ocrb, fichier `ocrb_int.traineddata`
  (blob git `131557c152ac8de11867ed0573c01810f9076fee`, 1 453 578 octets), compressé par gzip.
- Licence : Apache-2.0.
