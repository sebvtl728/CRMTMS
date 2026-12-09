"""Prints the text of a photo given on stdin (JPEG or PNG bytes), one line per
text box, top to bottom, read by RapidOCR with the models bundled in its
package (Apache-2.0, see README.md). The photo is never written and nothing is
downloaded. Exit code 1 when the bytes are not an image."""

import sys

import cv2
import numpy as np
from rapidocr import RapidOCR

image = cv2.imdecode(np.frombuffer(sys.stdin.buffer.read(), np.uint8), cv2.IMREAD_COLOR)
if image is None:
    sys.exit(1)
for text in RapidOCR()(image).txts or ():
    print(text)
