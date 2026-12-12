import { Buffer } from 'node:buffer'
import { describe, expect, it } from 'vitest'
import { readAudioTags } from './audioTags'

function riffChunk(id: string, value: Buffer): Buffer<ArrayBuffer> {
  const header = Buffer.alloc(8)
  header.write(id, 0)
  header.writeUInt32LE(value.length, 4)
  return Buffer.concat([header, value, Buffer.alloc(value.length % 2)])
}

function atom(id: string, ...values: Buffer[]): Buffer<ArrayBuffer> {
  const header = Buffer.alloc(8)
  header.writeUInt32BE(8 + values.reduce((total, value) => total + value.length, 0), 0)
  header.write(id, 4, 'latin1')
  return Buffer.concat([header, ...values])
}

function id3Frame(id: string, value: Buffer): Buffer<ArrayBuffer> {
  const header = Buffer.alloc(10)
  header.write(id, 0)
  header.writeUInt32BE(value.length, 4)
  return Buffer.concat([header, value])
}

function ebml(id: number[], ...values: Buffer[]): Buffer<ArrayBuffer> {
  const size = values.reduce((total, value) => total + value.length, 0)
  if (size >= 127) throw new RangeError('Fixture uses one-byte element sizes')
  return Buffer.concat([Buffer.from([...id, 0x80 | size]), ...values])
}

describe('readAudioTags', () => {
  it('reads ID3v2 artist and title in different encodings', async () => {
    const artist = id3Frame('TPE1', Buffer.concat([Buffer.from([1, 255, 254]), Buffer.from('Кино', 'utf16le')]))
    const title = id3Frame('TIT2', Buffer.concat([Buffer.from([3]), Buffer.from('Группа крови')]))
    const header = Buffer.from([73, 68, 51, 4, 0, 0, 0, 0, 0, artist.length + title.length])
    await expect(readAudioTags(new Blob([header, artist, title]))).resolves.toEqual({ artist: 'Кино', title: 'Группа крови' })
  })

  it('reads an ID3v1 title when the artist tag is absent', async () => {
    const tag = Buffer.alloc(128)
    tag.write('TAGSong', 0)
    await expect(readAudioTags(new Blob([Buffer.alloc(64), tag]))).resolves.toEqual({ title: 'Song' })
  })

  it('reads WAV INFO after an audio chunk', async () => {
    const info = riffChunk('LIST', Buffer.concat([
      Buffer.from('INFO'),
      riffChunk('IART', Buffer.from(' Artist\0')),
      riffChunk('INAM', Buffer.from('Song\0')),
    ]))
    const wave = riffChunk('RIFF', Buffer.concat([Buffer.from('WAVE'), riffChunk('data', Buffer.alloc(512)), info]))
    await expect(readAudioTags(new Blob([wave]))).resolves.toEqual({ artist: 'Artist', title: 'Song' })
  })

  it('reads the text tags of MPEG-4 audio', async () => {
    const utf8Type = Buffer.from([0, 0, 0, 1, 0, 0, 0, 0])
    const items = atom('ilst',
      atom('©ART', atom('data', utf8Type, Buffer.from('Artist'))),
      atom('©nam', atom('data', utf8Type, Buffer.from('Песня'))),
    )
    const mp4 = new Blob([atom('ftyp', Buffer.from('M4A ')), atom('moov', atom('udta', atom('meta', Buffer.alloc(4), items)))])
    await expect(readAudioTags(mp4)).resolves.toEqual({ artist: 'Artist', title: 'Песня' })
  })

  it('reads Opus comments in an Ogg page', async () => {
    const comment = Buffer.from('ARTIST=Artist')
    const lengths = Buffer.alloc(12)
    lengths.writeUInt32LE(1, 4)
    lengths.writeUInt32LE(comment.length, 8)
    const packet = Buffer.concat([Buffer.from('OpusTags'), lengths, comment])
    const head = Buffer.alloc(27)
    head.write('OggS', 0)
    head[26] = 2
    const ogg = new Blob([head, Uint8Array.of(8, packet.length), Buffer.from('OpusHead'), packet])
    await expect(readAudioTags(ogg)).resolves.toEqual({ artist: 'Artist' })
  })

  it('reads Matroska text tags from a WebM segment', async () => {
    const tag = ebml([0x67, 0xc8],
      ebml([0x45, 0xa3], Buffer.from('TITLE')),
      ebml([0x44, 0x87], Buffer.from('Song')),
    )
    const tags = ebml([0x12, 0x54, 0xc3, 0x67], ebml([0x73, 0x73], tag))
    const webm = new Blob([ebml([0x1a, 0x45, 0xdf, 0xa3]), ebml([0x18, 0x53, 0x80, 0x67], tags)])
    await expect(readAudioTags(webm)).resolves.toEqual({ title: 'Song' })
  })

  it('returns no tags for untagged and truncated files', async () => {
    await expect(readAudioTags(new Blob([Buffer.from('audio')]))).resolves.toBeNull()
    await expect(readAudioTags(new Blob([Buffer.from([73, 68, 51, 3, 0, 0, 0, 0, 1, 0])]))).resolves.toBeNull()
  })
})
