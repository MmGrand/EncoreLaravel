import { ref } from 'vue'
import type { AudioTags } from './audioTags'
import type { Quiz, QuizAnswerMode, QuizQuestion, QuizTextAnswer } from '../stores/quiz'

export interface EditorQuestion {
  key: string
  question: QuizQuestion
  audio: Blob | null
  sourceName?: string
  sourceTags?: AudioTags
}

export interface QuizDraft {
  version: 1
  title: string
  description: string
  answerMode?: QuizAnswerMode
  questions: EditorQuestion[]
  serverUpdatedAt: string | null
}

export function newQuestion(answerMode: QuizAnswerMode = 'choice'): EditorQuestion {
  const question: QuizQuestion = { text: '', audio_path: '', options: [] }
  prepareQuestion(question, answerMode)
  return {
    key: crypto.randomUUID(),
    question,
    audio: null,
  }
}

export function prepareQuestion(question: QuizQuestion, answerMode: QuizAnswerMode): void {
  if (answerMode === 'text') {
    question.text_answer ??= { artist: '', song_title: '', alternatives: [], excluded: [] }
  } else if (question.options.length === 0) {
    question.options = [{ text: '', is_correct: true }, { text: '', is_correct: false }]
  }
}

function isTextAnswer(value: unknown): value is QuizTextAnswer {
  return !!value && typeof value === 'object' &&
    'artist' in value && typeof value.artist === 'string' &&
    'song_title' in value && typeof value.song_title === 'string' &&
    'alternatives' in value && Array.isArray(value.alternatives) &&
    value.alternatives.every((item: unknown) => typeof item === 'string') &&
    'excluded' in value && Array.isArray(value.excluded) &&
    value.excluded.every((item: unknown) => typeof item === 'string')
}

function isAudioTags(value: unknown): value is AudioTags {
  return !!value && typeof value === 'object' &&
    (!('artist' in value) || typeof value.artist === 'string') &&
    (!('title' in value) || typeof value.title === 'string')
}

export function useQuizDraft() {
  const title = ref('')
  const description = ref('')
  const answerMode = ref<QuizAnswerMode>('choice')
  const questions = ref<EditorQuestion[]>([])
  const serverUpdatedAt = ref<string | null>(null)

  function populate(quiz: Quiz): void {
    title.value = quiz.title
    description.value = quiz.description ?? ''
    answerMode.value = quiz.answer_mode ?? 'choice'
    serverUpdatedAt.value = quiz.updated_at ?? null
    questions.value = quiz.questions.map((question) => ({
      key: crypto.randomUUID(),
      question: {
        ...question,
        options: question.options.map(option => ({ ...option })),
        ...(question.text_answer && { text_answer: {
          ...question.text_answer,
          alternatives: [...question.text_answer.alternatives],
          excluded: [...question.text_answer.excluded],
        } }),
      },
      audio: null,
    }))
  }

  function snapshot(): QuizDraft {
    return {
      version: 1,
      title: title.value,
      description: description.value,
      answerMode: answerMode.value,
      serverUpdatedAt: serverUpdatedAt.value,
      questions: questions.value.map(({ key, question, audio, sourceName, sourceTags }) => ({
        key,
        question: JSON.parse(JSON.stringify(question)) as QuizQuestion,
        audio,
        ...(sourceName !== undefined && { sourceName }),
        ...(sourceTags && { sourceTags: { ...sourceTags } }),
      })),
    }
  }

  function restore(draft: QuizDraft): void {
    title.value = draft.title
    description.value = draft.description
    answerMode.value = draft.answerMode ?? 'choice'
    serverUpdatedAt.value = draft.serverUpdatedAt
    questions.value = draft.questions
  }

  return { title, description, answerMode, questions, serverUpdatedAt, populate, snapshot, restore }
}

function openDatabase(): Promise<IDBDatabase> {
  return new Promise((resolve, reject) => {
    const request = indexedDB.open('encore-quiz-drafts', 1)
    request.onupgradeneeded = () => request.result.createObjectStore('drafts')
    request.onsuccess = () => resolve(request.result)
    request.onerror = () => reject(request.error)
    request.onblocked = () => reject(new Error('Хранилище черновиков заблокировано другой вкладкой.'))
  })
}

async function transaction<T>(mode: IDBTransactionMode, operation: (store: IDBObjectStore) => IDBRequest<T>): Promise<T> {
  const database = await openDatabase()
  return new Promise((resolve, reject) => {
    try {
      const tx = database.transaction('drafts', mode)
      const request = operation(tx.objectStore('drafts'))
      tx.oncomplete = () => { database.close(); resolve(request.result) }
      tx.onerror = () => { database.close(); reject(tx.error) }
      tx.onabort = () => { database.close(); reject(tx.error) }
    } catch (error) {
      database.close()
      reject(error)
    }
  })
}

export async function readDraft(key: string): Promise<QuizDraft | undefined> {
  const draft: unknown = await transaction('readonly', (store) => store.get(key))
  if (draft === undefined) return undefined
  if (!draft || typeof draft !== 'object' || !('version' in draft) || draft.version !== 1 ||
      !('questions' in draft) || !Array.isArray(draft.questions) ||
      !('title' in draft) || typeof draft.title !== 'string' ||
      !('description' in draft) || typeof draft.description !== 'string' ||
      ('answerMode' in draft && draft.answerMode !== 'choice' && draft.answerMode !== 'text') ||
      !('serverUpdatedAt' in draft) || (draft.serverUpdatedAt !== null && typeof draft.serverUpdatedAt !== 'string') ||
      !draft.questions.every((item: unknown) => {
        if (!item || typeof item !== 'object' || !('key' in item) || typeof item.key !== 'string' ||
            !('audio' in item) || (item.audio !== null && !(item.audio instanceof Blob)) ||
            ('sourceName' in item && typeof item.sourceName !== 'string') ||
            ('sourceTags' in item && !isAudioTags(item.sourceTags)) ||
            !('question' in item) || !item.question || typeof item.question !== 'object') return false
        const question = item.question
        return 'text' in question && typeof question.text === 'string' &&
          (!('deezer_track' in question) || (!!question.deezer_track && typeof question.deezer_track === 'object' &&
            'id' in question.deezer_track && Number.isSafeInteger(question.deezer_track.id) &&
            'title' in question.deezer_track && typeof question.deezer_track.title === 'string' &&
            'artist' in question.deezer_track && typeof question.deezer_track.artist === 'string' &&
            (!('artists' in question.deezer_track) || (Array.isArray(question.deezer_track.artists) &&
              question.deezer_track.artists.every((artist: unknown) => typeof artist === 'string'))))) &&
          'audio_path' in question && typeof question.audio_path === 'string' &&
          ('text_answer' in question ? isTextAnswer(question.text_answer) :
            !('answerMode' in draft) || draft.answerMode !== 'text') &&
          'options' in question && Array.isArray(question.options) &&
          question.options.every((option: unknown) => !!option && typeof option === 'object' &&
            'text' in option && typeof option.text === 'string' &&
            'is_correct' in option && typeof option.is_correct === 'boolean')
      })) {
    throw new Error('Черновик повреждён или имеет неподдерживаемый формат.')
  }
  return draft as QuizDraft
}

export function writeDraft(key: string, draft: QuizDraft): Promise<IDBValidKey> {
  return transaction('readwrite', (store) => store.put(draft, key))
}

export async function deleteDraft(key: string): Promise<void> {
  await transaction('readwrite', (store) => store.delete(key))
}
