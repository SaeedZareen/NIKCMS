"""A deterministic synthetic RGB PNG below the Apache 1 MiB file limit."""
from pathlib import Path
import random,struct,sys,zlib
w,h=640,480
rng=random.Random(497)
def chunk(tag,data):
    return struct.pack('>I',len(data))+tag+data+struct.pack('>I',zlib.crc32(tag+data)&0xffffffff)
pixels=b''.join(b'\x00'+rng.randbytes(w*3) for _ in range(h))
blob=b'\x89PNG\r\n\x1a\n'+chunk(b'IHDR',struct.pack('>IIBBBBB',w,h,8,2,0,0,0))+chunk(b'IDAT',zlib.compress(pixels,1))+chunk(b'IEND',b'')
assert len(blob)<1024*1024
Path(sys.argv[1]).write_bytes(blob)
print('Synthetic thumbnail fixture:',w,h,len(blob))
