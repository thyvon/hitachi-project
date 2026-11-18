export default {
  api: {
    input: "http://localhost:8000/docs/api.json",
    output: {
      target: "./src/lib/api/generated.ts",
      schemas: "./src/lib/api/model",
      mock: false,
    },
    client: "react-query",
    override: {
      query: {
        useQuery: true,
        useSuspenseQuery: true,
      },
    },
    baseUrl: "${process.env.NEXT_PUBLIC_API_URL}/api",
  },
}
