import { Buffer } from 'node:buffer'

export function wavFixture(durationSeconds: number, sampleRate = 44100): Buffer {
  const sampleCount = durationSeconds * sampleRate
  const dataSize = sampleCount * 2
  const wav = Buffer.alloc(44 + dataSize)

  wav.write('RIFF', 0)
  wav.writeUInt32LE(wav.length - 8, 4)
  wav.write('WAVE', 8)
  wav.write('fmt ', 12)
  wav.writeUInt32LE(16, 16)
  wav.writeUInt16LE(1, 20)
  wav.writeUInt16LE(1, 22)
  wav.writeUInt32LE(sampleRate, 24)
  wav.writeUInt32LE(sampleRate * 2, 28)
  wav.writeUInt16LE(2, 32)
  wav.writeUInt16LE(16, 34)
  wav.write('data', 36)
  wav.writeUInt32LE(dataSize, 40)

  for (let frame = 0; frame < sampleCount; frame += 1) {
    wav.writeInt16LE(Math.round(Math.sin(2 * Math.PI * 440 * frame / sampleRate) * 4000), 44 + frame * 2)
  }

  return wav
}
