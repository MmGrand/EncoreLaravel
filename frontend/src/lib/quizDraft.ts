import { ref } from 'vue'
import type { Quiz, QuizQuestion } from '../stores/quiz'

export interface EditorQuestion {
  key: string
  question: QuizQuestion
  audio: Blob | null
}

export interface QuizDraft {
  version: 1
  title: string
  description: string
  questions: EditorQuestion[]
  serverUpdatedAt: string | null
}

export function newQuestion(): EditorQuestion {
  return {
    key: crypto.randomUUID(),
    question: { text: '', audio_path: '', options: [{ text: '', is_correct: true }, { text: '', is_correct: false }] },
    audio: null,
  }
}

export function useQuizDraft() {
  const title = ref('')
  const description = ref('')
  const questions = ref<EditorQuestion[]>([])
  const serverUpdatedAt = ref<string | null>(null)

  function populate(quiz: Quiz): void {
    title.value = quiz.title
    description.value = quiz.description ?? ''
    serverUpdatedAt.value = quiz.updated_at ?? null
    questions.value = quiz.questions.map((question) => ({
      key: crypto.randomUUID(),
      question,
      audio: null,
    }))
  }

  function snapshot(): QuizDraft {
    return {
      version: 1,
      title: title.value,
      description: description.value,
      serverUpdatedAt: serverUpdatedAt.value,
      questions: questions.value.map(({ key, question, audio }) => ({
        key,
        question: JSON.parse(JSON.stringify(question)) as QuizQuestion,
        audio,
      })),
    }
  }

  function restore(draft: QuizDraft): void {
    title.value = draft.title
    description.value = draft.description
    serverUpdatedAt.value = draft.serverUpdatedAt
    questions.value = draft.questions
  }

  return { title, description, questions, serverUpdatedAt, populate, snapshot, restore }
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
      !('serverUpdatedAt' in draft) || (draft.serverUpdatedAt !== null && typeof draft.serverUpdatedAt !== 'string') ||
      !draft.questions.every((item: unknown) => {
        if (!item || typeof item !== 'object' || !('key' in item) || typeof item.key !== 'string' ||
            !('audio' in item) || (item.audio !== null && !(item.audio instanceof Blob)) ||
            !('question' in item) || !item.question || typeof item.question !== 'object') return false
        const question = item.question
        return 'text' in question && typeof question.text === 'string' &&
          'audio_path' in question && typeof question.audio_path === 'string' &&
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
