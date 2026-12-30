export type Seller = {
  id: number
  name: string
  slug: string
}

export type Offer = {
  id: number
  price_minor: number
  currency: string
  region: string
  seller: Seller
}

export type Product = {
  id: number
  name: string
  slug: string
  platform: string
  description: string | null
  image_url: string | null
  minimum_price_minor: number
  currency: string
  offers?: Offer[]
}

export type ApiPage<T> = {
  data: T[]
  links: {
    first: string | null
    last: string | null
    prev: string | null
    next: string | null
  }
  meta: {
    current_page: number
    last_page: number
    per_page: number
    total: number
  }
}
