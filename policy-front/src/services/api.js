import axios from "axios";

const axiosInstance = axios.create({
  baseURL: "http://localhost:8000/api",
  withCredentials: true,
  headers: {
    "Content-Type": "application/json",
    Accept: "application/json",
    "X-Requested-With": "XMLHttpRequest",
  },
});

// Enhanced request interceptor
axiosInstance.interceptors.request.use(
  (config) => {
    console.log("🔄 API Request:", config.method?.toUpperCase(), config.url);
    console.log("🍪 Current Cookies:", document.cookie);
    return config;
  },
  (error) => Promise.reject(error)
);

// Enhanced response interceptor
axiosInstance.interceptors.response.use(
  (response) => {
    console.log("✅ API Response:", response.status, response.config.url);
    console.log("🍪 Response Cookies should be set");
    return response;
  },
  (error) => {
    console.log("❌ API Error:", error.response?.status, error.config.url);
    console.log("❌ Error Details:", error.response?.data);

    if (error.response?.status === 401) {
      console.log("🔐 Unauthorized - redirecting to login");
      // Don't redirect immediately, let the app handle it
    }

    return Promise.reject(error);
  }
);

export default axiosInstance;
